<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Application\Actions;

use App\Modules\Catalog\Contracts\CatalogService;
use App\Modules\Catalog\Contracts\DTOs\PropertyDTO;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Contracts\PricingService;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Modules\Platform\Application\Notifications\Notification;
use App\Modules\Platform\Application\Notifications\NotificationDispatcher;
use App\Modules\Reservations\Application\Support\ResolvesCancellationPolicy;
use App\Modules\Reservations\Application\Support\ResolvesReservationAggregate;
use App\Modules\Reservations\Contracts\DTOs\CancellationOutcomeDTO;
use App\Modules\Reservations\Contracts\DTOs\ReservationDTO;
use App\Modules\Reservations\Contracts\ReservationRepository;
use App\Modules\Reservations\Contracts\StayLedger;
use App\Modules\Reservations\Domain\CancellationFeeCalculator;
use App\Modules\Reservations\Domain\Exceptions\ReservationNotFoundException;
use App\Modules\Reservations\Domain\ReservationStatus;
use App\Modules\Reservations\Infrastructure\Notifications\ReservationCancelledMail;
use App\Support\Date\PropertyClock;
use App\Support\Money\Money;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a reservation.
 *
 * Idempotent: calling cancel on a reservation that is already `cancelled`
 * returns the recorded outcome without releasing inventory a second time,
 * posting a second fee, or sending a second notification.
 *
 * For a `pending_payment` reservation the temporary inventory hold is
 * released with zero fee (the stay was never confirmed). For a `confirmed`
 * reservation the cancellation policy fee is calculated in the property's
 * timezone, sold inventory units and any assigned room nights are returned,
 * a fee entry is posted to the stay ledger when positive, and a locale-aware
 * cancellation email is dispatched after commit when an address is provided.
 */
final readonly class CancelReservationAction
{
    use ResolvesCancellationPolicy;
    use ResolvesReservationAggregate;

    public function __construct(
        private ReservationRepository $reservations,
        private InventoryService $inventoryService,
        private PricingService $pricingService,
        private CatalogService $catalogService,
        private StayLedger $ledger,
        private CancellationFeeCalculator $calculator,
        private NotificationDispatcher $notifications,
        private Auditor $auditor,
        private PropertyClock $clock,
    ) {}

    public function execute(
        int $organizationId,
        int $reservationId,
        ?string $reason = null,
        ?DateTimeImmutable $at = null,
        ?string $notifyEmail = null,
        string $notifyLocale = 'en',
        ?int $actorId = null,
    ): CancellationOutcomeDTO {
        $initial = $this->reservations->find($organizationId, $reservationId);

        if ($initial === null) {
            throw ReservationNotFoundException::forId($reservationId);
        }

        if ($initial->status === ReservationStatus::Cancelled->value) {
            return $this->alreadyCancelledOutcome($organizationId, $initial);
        }

        $at ??= new DateTimeImmutable;

        /**
         * @var array{
         *     reservation: ReservationDTO,
         *     fee: Money,
         *     nights_released: int,
         *     property: PropertyDTO|null,
         *     already_processed: bool
         * } $result
         */
        $result = DB::transaction(function () use (
            $organizationId,
            $reservationId,
            $reason,
            $at,
            $actorId,
        ): array {
            $stored = $this->reservations->find($organizationId, $reservationId);

            if ($stored === null) {
                throw ReservationNotFoundException::forId($reservationId);
            }

            if ($stored->status === ReservationStatus::Cancelled->value) {
                $payload = $this->reservations->latestEventPayload($organizationId, $reservationId, 'cancelled');

                return [
                    'reservation' => $stored,
                    'fee' => Money::ofMinor((int) ($payload['fee_minor'] ?? 0), $stored->currency),
                    'nights_released' => 0,
                    'property' => null,
                    'already_processed' => true,
                ];
            }

            $reservation = $this->aggregate($stored);
            $previousStatus = $reservation->status();

            // Validate and perform the state machine transition first so an
            // illegal transition (e.g. checked_in -> cancelled) fails before
            // touching inventory or folio.
            $reservation->cancel($reason);

            $property = $this->catalogService->getProperty($reservation->propertyId);
            [$policyId, $policy] = $this->resolvePolicy(
                $reservation,
                $this->pricingService,
                $this->catalogService,
            );

            $fee = $previousStatus === ReservationStatus::Confirmed
                ? $this->calculator->calculateCancellationFee(
                    reservation: $reservation,
                    policy: $policy,
                    propertyTimezone: $property !== null ? $property->timezone : 'UTC',
                    checkInTime: $property !== null ? $property->checkInTime : '14:00',
                    cancelledAt: $at,
                )
                : Money::zero($reservation->currency);

            $nightsReleased = 0;

            if ($previousStatus === ReservationStatus::PendingPayment) {
                if ($reservation->holdId() !== null) {
                    $this->inventoryService->releaseHold(
                        holdId: $reservation->holdId(),
                        reason: $reason ?? 'reservation cancelled',
                        userId: $actorId,
                    );
                }

                $nightsReleased = $reservation->nightsCount();
            } else {
                foreach ($reservation->rooms() as $room) {
                    $dates = array_map(
                        static fn (array $night): string => (string) $night['date'],
                        $room->nights,
                    );

                    if ($dates !== []) {
                        $this->inventoryService->releaseSoldUnits(
                            propertyId: $reservation->propertyId,
                            roomTypeId: $room->roomTypeId,
                            dates: $dates,
                            units: 1,
                            userId: $actorId,
                        );

                        $nightsReleased += count($dates);
                    }
                }
            }

            // Free any physical room unit nights booked for this reservation (invariant 7).
            foreach ($reservation->rooms() as $room) {
                if ($room->id !== null) {
                    $this->reservations->releaseNights($organizationId, $room->id);
                }
            }

            if ($fee->isPositive()) {
                $businessDate = $this->clock
                    ->businessDate($property !== null ? $property->timezone : 'UTC', $at)
                    ->toString();

                $this->ledger->open(
                    $reservation->propertyId,
                    $reservationId,
                    $reservation->currency(),
                );

                $this->ledger->charge(
                    reservationId: $reservationId,
                    amountMinor: $fee->amountMinor,
                    businessDate: $businessDate,
                    source: 'cancellation_fee',
                    userId: $actorId,
                );
            }

            $this->reservations->save($reservation);

            foreach ($reservation->pullEvents() as $event) {
                $this->reservations->appendEvent(
                    organizationId: $organizationId,
                    reservationId: $reservationId,
                    type: 'cancelled',
                    payload: [
                        'fee_minor' => $fee->amountMinor,
                        'currency' => $fee->currencyCode,
                        'reason' => $reason,
                        'policy_id' => $policyId,
                        'nights_released' => $nightsReleased,
                    ],
                    actorId: $actorId,
                );

                event($event);
            }

            $this->auditor->recordCustom(
                'reservation.cancelled',
                new SubjectChange(
                    subjectId: $reservationId,
                    subjectType: 'Reservation',
                    oldValues: ['status' => $previousStatus->value],
                    newValues: [
                        'status' => ReservationStatus::Cancelled->value,
                        'fee_minor' => $fee->amountMinor,
                        'currency' => $fee->currencyCode,
                    ],
                    metadata: [
                        'actor_id' => $actorId,
                        'reason' => $reason,
                        'policy_id' => $policyId,
                        'nights_released' => $nightsReleased,
                    ],
                ),
                new TenantHint(
                    organizationId: $organizationId,
                    propertyId: $reservation->propertyId,
                ),
            );

            $updated = $this->reservations->find($organizationId, $reservationId)
                ?? throw ReservationNotFoundException::forId($reservationId);

            return [
                'reservation' => $updated,
                'fee' => $fee,
                'nights_released' => $nightsReleased,
                'property' => $property,
                'already_processed' => false,
            ];
        });

        $notificationSent = false;

        if (! $result['already_processed'] && $notifyEmail !== null && trim($notifyEmail) !== '') {
            $deliveries = $this->notifications->dispatch(new Notification(
                organizationId: $organizationId,
                propertyId: $result['reservation']->propertyId,
                channel: 'mail',
                mailable: ReservationCancelledMail::class,
                locale: $notifyLocale,
                arguments: [
                    'reservationCode' => $result['reservation']->code,
                    'propertyName' => $result['property'] !== null ? $result['property']->name : 'Stayflow',
                    'arrival' => $result['reservation']->arrival,
                    'departure' => $result['reservation']->departure,
                    'feeMinor' => $result['fee']->amountMinor,
                    'currency' => $result['fee']->currencyCode,
                    'reason' => $reason,
                ],
                recipients: [trim($notifyEmail)],
            ));

            $notificationSent = $deliveries !== [] && $deliveries[0]->status === 'sent';
        }

        return new CancellationOutcomeDTO(
            reservation: $result['reservation'],
            feeMinor: $result['fee']->amountMinor,
            currency: $result['fee']->currencyCode,
            alreadyProcessed: $result['already_processed'],
            nightsReleased: $result['nights_released'],
            notificationSent: $notificationSent,
        );
    }

    private function alreadyCancelledOutcome(int $organizationId, ReservationDTO $stored): CancellationOutcomeDTO
    {
        $payload = $this->reservations->latestEventPayload($organizationId, $stored->id, 'cancelled');

        return new CancellationOutcomeDTO(
            reservation: $stored,
            feeMinor: (int) ($payload['fee_minor'] ?? 0),
            currency: $stored->currency,
            alreadyProcessed: true,
            nightsReleased: 0,
            notificationSent: false,
        );
    }
}
