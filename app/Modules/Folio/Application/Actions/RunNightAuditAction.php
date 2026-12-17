<?php

declare(strict_types=1);

namespace App\Modules\Folio\Application\Actions;

use App\Modules\Folio\Contracts\DTOs\NightAuditReportDTO;
use App\Modules\Folio\Contracts\FolioPropertyLookup;
use App\Modules\Folio\Contracts\FolioRepository;
use App\Modules\Folio\Contracts\NightAuditRepository;
use App\Modules\Folio\Contracts\PaymentRepository;
use App\Modules\Folio\Domain\Events\BusinessDateClosed;
use App\Modules\Folio\Domain\Exceptions\NightAuditPropertyNotFoundException;
use App\Modules\Folio\Domain\FolioEntry;
use App\Modules\Folio\Domain\NightAuditReportBuilder;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Modules\Reservations\Contracts\DTOs\ReservationDTO;
use App\Modules\Reservations\Contracts\ReservationRepository;
use App\Support\Date\StayDate;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Execute the Night Audit and Business Date Close for a property (task P2-13).
 *
 * Guarantees:
 *  1. Safe to re-run (idempotent): if the business date was already closed by
 *     night audit, returns the persisted report with `alreadyClosed = true`
 *     without posting any additional room charges or emitting duplicate events.
 *  2. Posts nightly room charges (`source = 'night_audit_room'`) for every
 *     in-house (`checked_in`) reservation covering `$businessDate` that does
 *     not already have a room charge posted for that business date.
 *  3. Locks the business date in `business_date_closures` inside the same
 *     transaction so subsequent postings on `$businessDate` are rejected
 *     (invariant 4 of docs/DOMAIN_MODEL.md §3).
 *  4. Builds and persists an exact integer-minor-unit audit report snapshot,
 *     records `folio.night_audit.completed` in `audit_logs`, and dispatches
 *     {@see BusinessDateClosed} after commit.
 */
final readonly class RunNightAuditAction
{
    public function __construct(
        private FolioPropertyLookup $properties,
        private ReservationRepository $reservations,
        private FolioRepository $folios,
        private PaymentRepository $payments,
        private NightAuditRepository $nightAudits,
        private NightAuditReportBuilder $reportBuilder,
        private Auditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        int $propertyId,
        string $businessDate,
        ?int $actorId = null,
    ): NightAuditReportDTO {
        $property = $this->properties->find($propertyId);

        if ($property === null || $property->organizationId !== $organizationId) {
            throw NightAuditPropertyNotFoundException::forProperty($propertyId);
        }

        $date = StayDate::fromString($businessDate);
        $dateString = $date->toString();
        $nextDateString = $date->plusDays(1)->toString();

        return DB::transaction(function () use (
            $organizationId,
            $property,
            $dateString,
            $nextDateString,
            $actorId,
        ): NightAuditReportDTO {
            $existing = $this->nightAudits->findForPropertyAndDate(
                $organizationId,
                $property->id,
                $dateString,
            );

            if ($existing !== null) {
                $this->folios->closeBusinessDate($organizationId, $property->id, $dateString);

                return $existing->withAlreadyClosed(true);
            }

            $inHouse = $this->reservations->listInHouseForPropertyOnDate(
                $organizationId,
                $property->id,
                $dateString,
            );

            $postedCount = 0;
            $skippedCount = 0;
            $postedTotal = Money::zero($property->currency);
            /** @var list<array<string, mixed>> $reservationPostings */
            $reservationPostings = [];

            foreach ($inHouse as $reservation) {
                $scheduledMinor = $this->scheduledRoomChargeForDate($reservation, $dateString);
                $folio = $this->folios->open(
                    organizationId: $organizationId,
                    propertyId: $property->id,
                    reservationId: $reservation->id,
                    currency: $reservation->currency,
                );

                $this->payments->lockFolioRow($organizationId, (int) $folio->id);
                $folio = $this->folios->find($organizationId, (int) $folio->id) ?? $folio;

                $alreadyPosted = $this->hasRoomChargeOnDate($folio->entries(), $dateString);

                if ($alreadyPosted || $scheduledMinor <= 0) {
                    $skippedCount++;
                    $reservationPostings[] = [
                        'reservation_id' => $reservation->id,
                        'reservation_code' => $reservation->code,
                        'folio_id' => $folio->id,
                        'amount_minor' => $scheduledMinor,
                        'currency' => $reservation->currency,
                        'action' => $alreadyPosted ? 'already_posted' : 'zero_charge',
                    ];

                    continue;
                }

                $chargeMoney = Money::ofMinor($scheduledMinor, $folio->currency());
                $entry = $folio->postCharge(
                    amount: $chargeMoney,
                    businessDate: $dateString,
                    source: 'night_audit_room',
                    actorId: $actorId,
                );

                $this->folios->save($folio);
                $persisted = $this->folios->appendEntry($folio, $entry);
                $folio->assignEntryId(count($folio->entries()) - 1, $persisted->id);

                $postedCount++;
                $postedTotal = $postedTotal->plus($chargeMoney);

                $reservationPostings[] = [
                    'reservation_id' => $reservation->id,
                    'reservation_code' => $reservation->code,
                    'folio_id' => $folio->id,
                    'folio_entry_id' => $persisted->id,
                    'amount_minor' => $scheduledMinor,
                    'currency' => $folio->currency(),
                    'action' => 'posted',
                ];
            }

            // Build the full property-day audit summary after all night-audit charges are posted.
            $dayEntries = $this->nightAudits->entriesForPropertyOnDate($organizationId, $property->id, $dateString);
            $summary = $this->reportBuilder->build($property->currency, $dayEntries);
            $openFolios = $this->nightAudits->openFolioTotals($organizationId, $property->id);

            // Lock the business date: invariant 4 rejects any subsequent entries on this date.
            $this->folios->closeBusinessDate($organizationId, $property->id, $dateString);

            $snapshot = [
                'property_id' => $property->id,
                'property_name' => $property->name,
                'business_date' => $dateString,
                'next_business_date' => $nextDateString,
                'currency' => $property->currency,
                'entries_count' => $summary->entriesCount,
                'postings' => $reservationPostings,
            ];

            $run = $this->nightAudits->recordRun(
                organizationId: $organizationId,
                propertyId: $property->id,
                businessDate: $dateString,
                nextBusinessDate: $nextDateString,
                currency: $property->currency,
                inHouseCount: count($inHouse),
                roomChargesPostedCount: $postedCount,
                roomChargesSkippedCount: $skippedCount,
                roomChargesPostedMinor: $postedTotal->amountMinor,
                totalRoomChargesMinor: $summary->totalRoomCharges->amountMinor,
                totalTaxesMinor: $summary->totalTaxes->amountMinor,
                totalOtherChargesMinor: $summary->totalOtherCharges->amountMinor,
                totalPaymentsMinor: $summary->totalPayments->amountMinor,
                totalRefundsMinor: $summary->totalRefunds->amountMinor,
                netFolioMovementMinor: $summary->netFolioMovement->amountMinor,
                openFoliosCount: $openFolios['count'],
                openFoliosBalanceMinor: $openFolios['balance_minor'],
                reportSnapshot: $snapshot,
                runBy: $actorId,
            );

            $this->auditor->recordCustom(
                event: 'folio.night_audit.completed',
                change: SubjectChange::custom(
                    subjectId: $run->id,
                    subjectType: 'night_audit_run',
                    metadata: [
                        'property_id' => $property->id,
                        'business_date' => $dateString,
                        'next_business_date' => $nextDateString,
                        'in_house_count' => $run->inHouseCount,
                        'room_charges_posted_count' => $run->roomChargesPostedCount,
                        'room_charges_posted_minor' => $run->roomChargesPostedMinor,
                        'net_folio_movement_minor' => $run->netFolioMovementMinor,
                        'currency' => $property->currency,
                        'run_by' => $actorId,
                    ],
                ),
                tenant: new TenantHint($organizationId, $property->id),
            );

            event(new BusinessDateClosed(
                organizationId: $organizationId,
                propertyId: $property->id,
                businessDate: $dateString,
                nextBusinessDate: $nextDateString,
                nightAuditRunId: $run->id,
            ));

            return $run;
        });
    }

    private function scheduledRoomChargeForDate(ReservationDTO $reservation, string $businessDate): int
    {
        $totalMinor = 0;

        foreach ($reservation->rooms as $room) {
            foreach ($room['nights'] as $night) {
                if ((string) $night['date'] === $businessDate) {
                    $totalMinor += (int) $night['price_minor'];
                }
            }
        }

        return $totalMinor;
    }

    /**
     * @param  list<FolioEntry>  $entries
     */
    private function hasRoomChargeOnDate(array $entries, string $businessDate): bool
    {
        foreach ($entries as $entry) {
            if ($entry->businessDate === $businessDate && NightAuditReportBuilder::isRoomCharge($entry)) {
                return true;
            }
        }

        return false;
    }
}
