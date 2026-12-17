<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Services;

use App\Modules\Folio\Application\Actions\GetBusinessDateStatusAction;
use App\Modules\Folio\Application\Actions\RunNightAuditAction;
use App\Modules\Folio\Contracts\DTOs\BusinessDateStatusDTO;
use App\Modules\Folio\Contracts\DTOs\NightAuditReportDTO;
use App\Modules\Folio\Contracts\FolioPropertyLookup;
use App\Modules\Folio\Contracts\NightAuditRepository;
use App\Modules\Folio\Contracts\NightAuditService;
use App\Modules\Folio\Domain\Exceptions\NightAuditPropertyNotFoundException;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Support\Date\StayDate;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Tenant-scoped Night Audit service (task P2-13).
 */
final readonly class EloquentNightAuditService implements NightAuditService
{
    public function __construct(
        private RunNightAuditAction $runNightAudit,
        private GetBusinessDateStatusAction $businessDateStatus,
        private FolioPropertyLookup $properties,
        private NightAuditRepository $nightAudits,
        private OrganizationContext $organizationContext,
    ) {}

    public function run(
        int $propertyId,
        string $businessDate,
        ?int $userId = null,
    ): NightAuditReportDTO {
        return $this->runNightAudit->execute(
            organizationId: $this->organizationId(),
            propertyId: $propertyId,
            businessDate: $businessDate,
            actorId: $userId,
        );
    }

    public function findReport(int $propertyId, string $businessDate): ?NightAuditReportDTO
    {
        $organizationId = $this->organizationId();
        $this->assertPropertyOwned($organizationId, $propertyId);

        $normalizedDate = StayDate::fromString($businessDate)->toString();

        return $this->nightAudits->findForPropertyAndDate($organizationId, $propertyId, $normalizedDate);
    }

    /**
     * @return list<NightAuditReportDTO>
     */
    public function listReports(int $propertyId, int $limit = 30): array
    {
        $organizationId = $this->organizationId();
        $this->assertPropertyOwned($organizationId, $propertyId);

        return $this->nightAudits->listForProperty($organizationId, $propertyId, $limit);
    }

    public function businessDateStatus(int $propertyId, ?DateTimeImmutable $at = null): BusinessDateStatusDTO
    {
        return $this->businessDateStatus->execute(
            organizationId: $this->organizationId(),
            propertyId: $propertyId,
            at: $at,
        );
    }

    private function assertPropertyOwned(int $organizationId, int $propertyId): void
    {
        $property = $this->properties->find($propertyId);

        if ($property === null || $property->organizationId !== $organizationId) {
            throw NightAuditPropertyNotFoundException::forProperty($propertyId);
        }
    }

    private function organizationId(): int
    {
        $organizationId = $this->organizationContext->current()?->organizationId;

        if ($organizationId === null) {
            throw new InvalidArgumentException(
                'A tenant context is required to work with night audit.'
            );
        }

        return $organizationId;
    }
}
