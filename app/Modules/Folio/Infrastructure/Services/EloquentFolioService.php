<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Services;

use App\Modules\Folio\Contracts\DTOs\FolioDTO;
use App\Modules\Folio\Contracts\FolioRepository;
use App\Modules\Folio\Contracts\FolioService;
use App\Modules\Folio\Domain\Exceptions\FolioNotFoundException;
use App\Modules\Folio\Domain\Folio;
use App\Modules\Folio\Domain\FolioEntry;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The folio of a reservation.
 *
 * Every posting happens in one transaction: the entry, the balance of the
 * folio and the payment are written together, or nothing is.
 *
 * The Folio module knows nothing about the reservations: the property and
 * the currency of a folio come from the caller, so the two modules do not
 * depend on each other.
 */
final readonly class EloquentFolioService implements FolioService
{
    public function __construct(
        private FolioRepository $folios,
        private OrganizationContext $organizationContext,
    ) {}

    public function openForReservation(int $propertyId, int $reservationId, string $currency = 'IDR'): FolioDTO
    {
        return DB::transaction(function () use ($propertyId, $reservationId, $currency): FolioDTO {
            $folio = $this->folios->open(
                organizationId: $this->organizationId(),
                propertyId: $propertyId,
                reservationId: $reservationId,
                currency: $currency,
            );

            $this->folios->save($folio);

            return $this->toDto($folio);
        });
    }

    public function charge(
        int $reservationId,
        int $amountMinor,
        string $businessDate,
        ?string $source = null,
        ?int $userId = null,
    ): FolioDTO {
        return $this->post(
            $reservationId,
            fn (Folio $folio): FolioEntry => $folio->postCharge(
                Money::ofMinor($amountMinor, $folio->currency()),
                $businessDate,
                $source,
                $userId,
            ),
        );
    }

    public function postTax(
        int $reservationId,
        int $amountMinor,
        string $businessDate,
        ?string $source = null,
        ?int $userId = null,
    ): FolioDTO {
        return $this->post(
            $reservationId,
            fn (Folio $folio): FolioEntry => $folio->postTax(
                Money::ofMinor($amountMinor, $folio->currency()),
                $businessDate,
                $source,
                $userId,
            ),
        );
    }

    public function payment(
        int $reservationId,
        int $amountMinor,
        string $method,
        string $idempotencyKey,
        string $businessDate,
        ?string $gatewayRef = null,
        ?int $userId = null,
    ): FolioDTO {
        return DB::transaction(function () use (
            $reservationId,
            $amountMinor,
            $method,
            $idempotencyKey,
            $businessDate,
            $gatewayRef,
            $userId,
        ): FolioDTO {
            $folio = $this->folioOf($reservationId);

            $entry = $folio->postPayment(
                Money::ofMinor($amountMinor, $folio->currency()),
                $businessDate,
                $method,
                $userId,
            );

            $this->persist($folio, $entry);

            $this->folios->recordPayment(
                organizationId: $folio->organizationId,
                folioId: (int) $folio->id,
                method: $method,
                amount: Money::ofMinor($amountMinor, $folio->currency()),
                idempotencyKey: $idempotencyKey,
                gatewayRef: $gatewayRef,
            );

            return $this->toDto($folio);
        });
    }

    public function refund(
        int $reservationId,
        int $amountMinor,
        string $businessDate,
        ?int $userId = null,
    ): FolioDTO {
        return $this->post(
            $reservationId,
            fn (Folio $folio): FolioEntry => $folio->postRefund(
                Money::ofMinor($amountMinor, $folio->currency()),
                $businessDate,
                'refund',
                $userId,
            ),
        );
    }

    public function adjust(
        int $reservationId,
        int $amountMinor,
        string $businessDate,
        ?int $userId = null,
    ): FolioDTO {
        return $this->post(
            $reservationId,
            fn (Folio $folio): FolioEntry => $folio->postAdjustment(
                Money::ofMinor($amountMinor, $folio->currency()),
                $businessDate,
                'adjustment',
                $userId,
            ),
        );
    }

    public function reverse(
        int $reservationId,
        int $entryId,
        int $amountMinor,
        string $businessDate,
        ?int $userId = null,
    ): FolioDTO {
        return $this->post(
            $reservationId,
            function (Folio $folio) use ($entryId, $amountMinor, $businessDate, $userId): FolioEntry {
                $entry = null;

                foreach ($folio->entries() as $candidate) {
                    if ($candidate->id === $entryId) {
                        $entry = $candidate;

                        break;
                    }
                }

                if ($entry === null) {
                    throw new InvalidArgumentException("The entry {$entryId} does not belong to this folio.");
                }

                return $folio->reverse(
                    $entry,
                    Money::ofMinor($amountMinor, $folio->currency()),
                    $businessDate,
                    'reversal',
                    $userId,
                );
            },
        );
    }

    public function balance(int $reservationId): int
    {
        return $this->folioOf($reservationId)->balance()->amountMinor;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function entries(int $reservationId): array
    {
        $entries = [];

        foreach ($this->folioOf($reservationId)->entries() as $entry) {
            $entries[] = $this->entryToArray($entry);
        }

        return $entries;
    }

    public function close(int $reservationId): FolioDTO
    {
        return DB::transaction(function () use ($reservationId): FolioDTO {
            $folio = $this->folioOf($reservationId);
            $folio->close();

            $this->folios->save($folio);

            return $this->toDto($folio);
        });
    }

    public function closeBusinessDate(int $propertyId, string $date): void
    {
        $this->folios->closeBusinessDate($this->organizationId(), $propertyId, $date);
    }

    /**
     * Post an entry and write it.
     *
     * @param  callable(Folio): FolioEntry  $posting
     */
    private function post(int $reservationId, callable $posting): FolioDTO
    {
        return DB::transaction(function () use ($reservationId, $posting): FolioDTO {
            $folio = $this->folioOf($reservationId);

            $entry = $posting($folio);

            $this->persist($folio, $entry);

            return $this->toDto($folio);
        });
    }

    /**
     * The folio of a reservation. It has to be opened first.
     */
    private function folioOf(int $reservationId): Folio
    {
        $folio = $this->folios->findForReservation($this->organizationId(), $reservationId);

        if ($folio === null) {
            throw FolioNotFoundException::forReservation($reservationId);
        }

        return $folio;
    }

    private function persist(Folio $folio, FolioEntry $entry): void
    {
        $this->folios->save($folio);

        $persisted = $this->folios->appendEntry($folio, $entry);

        $folio->assignEntryId(count($folio->entries()) - 1, $persisted->id);
    }

    private function organizationId(): int
    {
        $organizationId = $this->organizationContext->current()?->organizationId;

        if ($organizationId === null) {
            throw new InvalidArgumentException(
                'A tenant context is required to work with the folio of an organization.'
            );
        }

        return $organizationId;
    }

    /**
     * @return array<string, mixed>
     */
    private function entryToArray(FolioEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'type' => $entry->type->value,
            'amount_minor' => $entry->amount->amountMinor,
            'currency' => $entry->amount->getCurrency()->getCurrencyCode(),
            'business_date' => $entry->businessDate,
            'reversal_of_id' => $entry->reversalOfId,
            'source' => $entry->source,
        ];
    }

    private function toDto(Folio $folio): FolioDTO
    {
        $entries = [];

        foreach ($folio->entries() as $entry) {
            $entries[] = $this->entryToArray($entry);
        }

        return new FolioDTO(
            id: (int) $folio->id,
            organizationId: $folio->organizationId,
            propertyId: $folio->propertyId,
            reservationId: $folio->reservationId,
            status: $folio->status()->value,
            currency: $folio->currency(),
            balanceMinor: $folio->balance()->amountMinor,
            entries: $entries,
        );
    }
}
