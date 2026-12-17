<?php

declare(strict_types=1);

namespace App\Modules\Platform\Domain\Import;

use App\Support\Date\StayDate;
use InvalidArgumentException;

/**
 * Pure domain row validator and normalizer for all 4 legacy CSV templates (task P2-16).
 */
final class ImportRowValidator
{
    private const MEAL_PLANS = ['room_only', 'breakfast', 'half_board', 'full_board', 'all_inclusive'];

    private const LANGUAGES = ['en', 'id', 'zh'];

    /**
     * @param  array<string, string>  $row
     * @return array{data: array<string, mixed>|null, errors: list<ImportRowError>}
     */
    public function validate(ImportEntityType $type, int $rowNumber, array $row): array
    {
        return match ($type) {
            ImportEntityType::RoomTypes => $this->validateRoomType($rowNumber, $row),
            ImportEntityType::RatePlans => $this->validateRatePlan($rowNumber, $row),
            ImportEntityType::Guests => $this->validateGuest($rowNumber, $row),
            ImportEntityType::Reservations => $this->validateReservation($rowNumber, $row),
        };
    }

    /**
     * @param  array<string, string>  $row
     * @return array{data: array<string, mixed>|null, errors: list<ImportRowError>}
     */
    private function validateRoomType(int $rowNumber, array $row): array
    {
        $errors = [];

        $code = strtoupper(trim($row['code'] ?? ''));
        $name = trim($row['name'] ?? '');
        $baseOccupancy = $this->parseInt($row['base_occupancy'] ?? '');
        $maxAdults = $this->parseInt($row['max_adults'] ?? '');
        $maxChildrenRaw = trim($row['max_children'] ?? '');
        $maxChildren = $maxChildrenRaw === '' ? 0 : $this->parseInt($maxChildrenRaw);
        $totalUnits = $this->parseInt($row['total_units'] ?? '');
        $status = strtolower(trim($row['status'] ?? 'active'));
        if ($status === '') {
            $status = 'active';
        }

        if ($code === '' || strlen($code) > 32) {
            $errors[] = new ImportRowError($rowNumber, 'code', 'Room type code must be 1 to 32 characters.');
        }
        if ($name === '' || strlen($name) > 100) {
            $errors[] = new ImportRowError($rowNumber, 'name', 'Room type name must be 1 to 100 characters.');
        }
        if ($baseOccupancy === null || $baseOccupancy < 1) {
            $errors[] = new ImportRowError($rowNumber, 'base_occupancy', 'Base occupancy must be an integer >= 1.');
        }
        if ($maxAdults === null || ($baseOccupancy !== null && $maxAdults < $baseOccupancy)) {
            $errors[] = new ImportRowError($rowNumber, 'max_adults', 'Max adults must be an integer >= base_occupancy.');
        }
        if ($maxChildren === null || $maxChildren < 0) {
            $errors[] = new ImportRowError($rowNumber, 'max_children', 'Max children must be an integer >= 0.');
        }
        if ($totalUnits === null || $totalUnits < 0) {
            $errors[] = new ImportRowError($rowNumber, 'total_units', 'Total units must be an integer >= 0.');
        }
        if (! in_array($status, ['active', 'inactive'], true)) {
            $errors[] = new ImportRowError($rowNumber, 'status', "Status must be 'active' or 'inactive'.");
        }

        if ($errors !== []) {
            return ['data' => null, 'errors' => $errors];
        }

        return [
            'data' => [
                'code' => $code,
                'name' => $name,
                'base_occupancy' => $baseOccupancy,
                'max_adults' => $maxAdults,
                'max_children' => $maxChildren,
                'total_units' => $totalUnits,
                'status' => $status,
            ],
            'errors' => [],
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return array{data: array<string, mixed>|null, errors: list<ImportRowError>}
     */
    private function validateRatePlan(int $rowNumber, array $row): array
    {
        $errors = [];

        $code = strtoupper(trim($row['code'] ?? ''));
        $name = trim($row['name'] ?? '');
        $mealPlan = strtolower(trim($row['meal_plan'] ?? 'room_only'));
        if ($mealPlan === '') {
            $mealPlan = 'room_only';
        }
        $isActiveRaw = strtolower(trim($row['is_active'] ?? 'true'));
        $isActive = $this->parseBool($isActiveRaw === '' ? 'true' : $isActiveRaw);
        $sortOrderRaw = trim($row['sort_order'] ?? '');
        $sortOrder = $sortOrderRaw === '' ? 0 : $this->parseInt($sortOrderRaw);

        if ($code === '' || strlen($code) > 32) {
            $errors[] = new ImportRowError($rowNumber, 'code', 'Rate plan code must be 1 to 32 characters.');
        }
        if ($name === '' || strlen($name) > 100) {
            $errors[] = new ImportRowError($rowNumber, 'name', 'Rate plan name must be 1 to 100 characters.');
        }
        if (! in_array($mealPlan, self::MEAL_PLANS, true)) {
            $errors[] = new ImportRowError($rowNumber, 'meal_plan', 'Meal plan must be one of: '.implode(', ', self::MEAL_PLANS).'.');
        }
        if ($isActive === null) {
            $errors[] = new ImportRowError($rowNumber, 'is_active', 'is_active must be true/false or 1/0.');
        }
        if ($sortOrder === null || $sortOrder < 0) {
            $errors[] = new ImportRowError($rowNumber, 'sort_order', 'sort_order must be an integer >= 0.');
        }

        if ($errors !== []) {
            return ['data' => null, 'errors' => $errors];
        }

        return [
            'data' => [
                'code' => $code,
                'name' => $name,
                'meal_plan' => $mealPlan,
                'is_active' => $isActive,
                'sort_order' => $sortOrder,
            ],
            'errors' => [],
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return array{data: array<string, mixed>|null, errors: list<ImportRowError>}
     */
    private function validateGuest(int $rowNumber, array $row): array
    {
        $errors = [];

        $firstName = trim($row['first_name'] ?? '');
        $lastName = trim($row['last_name'] ?? '');
        $email = trim($row['email'] ?? '');
        $phone = trim($row['phone'] ?? '');
        $country = strtoupper(trim($row['country'] ?? ''));
        $language = strtolower(trim($row['language'] ?? 'en'));
        if ($language === '') {
            $language = 'en';
        }

        if ($firstName === '' || strlen($firstName) > 100) {
            $errors[] = new ImportRowError($rowNumber, 'first_name', 'First name must be 1 to 100 characters.');
        }
        if ($lastName === '' || strlen($lastName) > 100) {
            $errors[] = new ImportRowError($rowNumber, 'last_name', 'Last name must be 1 to 100 characters.');
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = new ImportRowError($rowNumber, 'email', 'Email must be a valid email address.');
        }
        if ($country !== '' && strlen($country) !== 2) {
            $errors[] = new ImportRowError($rowNumber, 'country', 'Country must be a 2-letter ISO code.');
        }
        if (! in_array($language, self::LANGUAGES, true)) {
            $errors[] = new ImportRowError($rowNumber, 'language', 'Language must be one of: en, id, zh.');
        }

        if ($errors !== []) {
            return ['data' => null, 'errors' => $errors];
        }

        return [
            'data' => [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email !== '' ? $email : null,
                'phone' => $phone !== '' ? $phone : null,
                'country' => $country !== '' ? $country : null,
                'language' => $language,
            ],
            'errors' => [],
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return array{data: array<string, mixed>|null, errors: list<ImportRowError>}
     */
    private function validateReservation(int $rowNumber, array $row): array
    {
        $errors = [];

        $externalRef = trim($row['external_ref'] ?? '');
        $roomTypeCode = strtoupper(trim($row['room_type_code'] ?? ''));
        $ratePlanCode = strtoupper(trim($row['rate_plan_code'] ?? ''));
        $arrivalRaw = trim($row['arrival'] ?? '');
        $departureRaw = trim($row['departure'] ?? '');
        $adults = $this->parseInt($row['adults'] ?? '');
        $childrenRaw = trim($row['children'] ?? '');
        $children = $childrenRaw === '' ? 0 : $this->parseInt($childrenRaw);
        $guestEmail = trim($row['guest_email'] ?? '');
        $guestFirstName = trim($row['guest_first_name'] ?? '');
        $guestLastName = trim($row['guest_last_name'] ?? '');
        $guestPhone = trim($row['guest_phone'] ?? '');

        if ($externalRef === '' || strlen($externalRef) > 48) {
            $errors[] = new ImportRowError($rowNumber, 'external_ref', 'external_ref must be 1 to 48 characters.');
        }
        if ($roomTypeCode === '') {
            $errors[] = new ImportRowError($rowNumber, 'room_type_code', 'room_type_code is required.');
        }
        if ($ratePlanCode === '') {
            $errors[] = new ImportRowError($rowNumber, 'rate_plan_code', 'rate_plan_code is required.');
        }

        $arrivalDate = null;
        $departureDate = null;

        try {
            $arrivalDate = StayDate::fromString($arrivalRaw);
        } catch (InvalidArgumentException) {
            $errors[] = new ImportRowError($rowNumber, 'arrival', 'arrival must be a valid YYYY-MM-DD date.');
        }

        try {
            $departureDate = StayDate::fromString($departureRaw);
        } catch (InvalidArgumentException) {
            $errors[] = new ImportRowError($rowNumber, 'departure', 'departure must be a valid YYYY-MM-DD date.');
        }

        if ($arrivalDate !== null && $departureDate !== null && ! $departureDate->isAfter($arrivalDate)) {
            $errors[] = new ImportRowError($rowNumber, 'departure', 'departure must be strictly after arrival.');
        }

        if ($adults === null || $adults < 1) {
            $errors[] = new ImportRowError($rowNumber, 'adults', 'adults must be an integer >= 1.');
        }
        if ($children === null || $children < 0) {
            $errors[] = new ImportRowError($rowNumber, 'children', 'children must be an integer >= 0.');
        }
        if ($guestFirstName === '') {
            $errors[] = new ImportRowError($rowNumber, 'guest_first_name', 'guest_first_name is required.');
        }
        if ($guestLastName === '') {
            $errors[] = new ImportRowError($rowNumber, 'guest_last_name', 'guest_last_name is required.');
        }
        if ($guestEmail !== '' && filter_var($guestEmail, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = new ImportRowError($rowNumber, 'guest_email', 'guest_email must be a valid email address.');
        }

        if ($errors !== []) {
            return ['data' => null, 'errors' => $errors];
        }

        return [
            'data' => [
                'external_ref' => $externalRef,
                'room_type_code' => $roomTypeCode,
                'rate_plan_code' => $ratePlanCode,
                'arrival' => $arrivalDate->toString(),
                'departure' => $departureDate->toString(),
                'adults' => $adults,
                'children' => $children,
                'guest_email' => $guestEmail !== '' ? $guestEmail : null,
                'guest_first_name' => $guestFirstName,
                'guest_last_name' => $guestLastName,
                'guest_phone' => $guestPhone !== '' ? $guestPhone : null,
            ],
            'errors' => [],
        ];
    }

    private function parseInt(string $value): ?int
    {
        $trimmed = trim($value);

        if ($trimmed === '' || preg_match('/^-?\d+$/', $trimmed) !== 1) {
            return null;
        }

        return (int) $trimmed;
    }

    private function parseBool(string $value): ?bool
    {
        return match ($value) {
            'true', '1', 'yes' => true,
            'false', '0', 'no' => false,
            default => null,
        };
    }
}
