<?php

declare(strict_types=1);

namespace App\Modules\Guests\Domain;

/**
 * Closed set of guest identity document types.
 */
enum IdentityDocumentType: string
{
    case Passport = 'passport';
    case NationalId = 'national_id';
    case DrivingLicense = 'driving_license';
    case ResidencePermit = 'residence_permit';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
