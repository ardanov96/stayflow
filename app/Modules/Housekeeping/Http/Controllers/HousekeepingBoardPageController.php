<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Http\Controllers;

use App\Modules\Housekeeping\Contracts\HousekeepingService;
use App\Modules\Platform\Contracts\OrganizationContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Mobile-friendly Inertia page for the Housekeeping Board (task P2-12).
 */
final class HousekeepingBoardPageController
{
    public function __construct(
        private readonly HousekeepingService $housekeeping,
        private readonly OrganizationContext $organizationContext,
    ) {}

    public function show(Request $request): Response
    {
        $propertyIdParam = $request->query('property_id');
        $propertyId = is_numeric($propertyIdParam)
            ? (int) $propertyIdParam
            : $this->organizationContext->current()?->propertyId;

        $board = null;

        if ($propertyId !== null && $propertyId > 0) {
            try {
                $board = $this->housekeeping->board($propertyId)->toArray();
            } catch (RuntimeException) {
                $board = null;
            }
        }

        return Inertia::render('Housekeeping/Board', [
            'board' => $board,
        ]);
    }
}
