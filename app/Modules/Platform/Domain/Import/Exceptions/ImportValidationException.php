<?php

declare(strict_types=1);

namespace App\Modules\Platform\Domain\Import\Exceptions;

use DomainException;

final class ImportValidationException extends DomainException
{
    public static function emptyFile(): self
    {
        return new self('The CSV file is empty or missing a header row.');
    }

    /**
     * @param  list<string>  $columns
     */
    public static function missingColumns(array $columns): self
    {
        return new self('Missing required CSV columns: '.implode(', ', $columns).'.');
    }

    public static function propertyNotFound(int $propertyId): self
    {
        return new self("Property {$propertyId} was not found in this organization.");
    }
}
