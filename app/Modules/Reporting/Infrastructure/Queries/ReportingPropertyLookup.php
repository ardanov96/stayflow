<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Infrastructure\Queries;

use App\Modules\Reporting\Domain\Exceptions\ReportingPropertyNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Tenant-scoped read-only property metadata lookup for Reporting queries.
 */
final class ReportingPropertyLookup
{
    public function findOrFail(int $organizationId, int $propertyId): ReportingPropertyContext
    {
        $row = DB::table('properties')
            ->select(['id', 'organization_id', 'name', 'currency', 'timezone'])
            ->where('organization_id', $organizationId)
            ->where('id', $propertyId)
            ->whereNull('deleted_at')
            ->first();

        if ($row === null) {
            throw ReportingPropertyNotFoundException::forProperty($propertyId);
        }

        return new ReportingPropertyContext(
            id: (int) $row->id,
            organizationId: (int) $row->organization_id,
            name: (string) $row->name,
            currency: (string) $row->currency,
            timezone: (string) $row->timezone,
        );
    }
}
