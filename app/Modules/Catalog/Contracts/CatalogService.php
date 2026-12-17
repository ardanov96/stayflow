<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Contracts;

use App\Modules\Catalog\Contracts\DTOs\PropertyDTO;
use App\Modules\Catalog\Contracts\DTOs\PropertyPolicyDTO;
use App\Modules\Catalog\Contracts\DTOs\RoomTypeDTO;
use App\Modules\Catalog\Contracts\DTOs\RoomUnitDTO;
use App\Modules\Catalog\Contracts\DTOs\TaxRuleDTO;
use App\Modules\Catalog\Domain\Policy\PolicyType;
use App\Modules\Catalog\Domain\Room\OccupancyState;
use App\Modules\Catalog\Domain\Room\RoomUnitStatus;

/**
 * Public contract interface for the Catalog module.
 *
 * Sibling modules (Inventory, Reservations, Folio, Distribution) interact
 * with Catalog strictly through this contract.
 */
interface CatalogService
{
    public function getProperty(int $propertyId): ?PropertyDTO;

    public function getRoomType(int $roomTypeId): ?RoomTypeDTO;

    /**
     * @return list<RoomTypeDTO>
     */
    public function getRoomTypesForProperty(int $propertyId): array;

    /**
     * @return list<TaxRuleDTO>
     */
    public function getTaxRulesForProperty(int $propertyId): array;

    public function getActiveRoomUnitsCount(int $roomTypeId): int;

    /**
     * The active room units of a room type.
     *
     * The PMS needs the physical rooms to assign them to a reservation
     * (task P2-05).
     *
     * @return list<RoomUnitDTO>
     */
    public function getRoomUnitsForType(int $roomTypeId): array;

    /**
     * Read a single physical room unit of the current organization.
     */
    public function getRoomUnit(int $roomUnitId): ?RoomUnitDTO;

    /**
     * All active physical room units of a property, ordered by floor and room number.
     *
     * @return list<RoomUnitDTO>
     */
    public function getRoomUnitsForProperty(int $propertyId): array;

    /**
     * Update the state of a physical room.
     *
     * The cleanliness and the occupancy are two different things, so
     * either of them may change alone.
     */
    public function updateRoomState(
        int $roomUnitId,
        ?RoomUnitStatus $status = null,
        ?OccupancyState $occupancy = null,
    ): void;

    /**
     * Read a policy of the current organization by its identifier.
     */
    public function getPolicy(int $policyId): ?PropertyPolicyDTO;

    /**
     * Read the active policy of a given type for a property.
     */
    public function getActivePolicyForProperty(int $propertyId, PolicyType $type): ?PropertyPolicyDTO;
}
