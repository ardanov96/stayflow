<?php

declare(strict_types=1);

namespace App\Modules\Platform\Domain\Import;

use App\Modules\Platform\Domain\Import\Exceptions\ImportValidationException;
use Generator;

/**
 * Constant-memory streaming CSV reader for legacy data imports (task P2-16).
 *
 * Strips UTF-8 BOM, normalizes header names to lowercase trimmed strings,
 * skips blank lines, and yields associative rows keyed by header name.
 */
final class CsvStreamReader
{
    /**
     * @param  resource  $stream
     * @param  list<string>  $requiredColumns
     * @return Generator<int, array<string, string>>
     */
    public function stream($stream, array $requiredColumns): Generator
    {
        $rawHeaders = fgetcsv($stream, 0, ',', '"', '');

        if (! is_array($rawHeaders)) {
            throw ImportValidationException::emptyFile();
        }

        $headers = [];
        foreach ($rawHeaders as $index => $col) {
            $name = trim((string) $col);
            if ($index === 0) {
                // Strip UTF-8 BOM if present on exported spreadsheets.
                $name = preg_replace('/^\xEF\xBB\xBF/', '', $name) ?? $name;
            }
            $headers[] = strtolower($name);
        }

        $missing = array_values(array_diff($requiredColumns, $headers));

        if ($missing !== []) {
            throw ImportValidationException::missingColumns($missing);
        }

        $headerCount = count($headers);
        $rowNumber = 1;

        while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $rowNumber++;

            if ($this->isBlankRow($values)) {
                continue;
            }

            /** @var array<string, string> $assoc */
            $assoc = [];
            for ($i = 0; $i < $headerCount; $i++) {
                $key = $headers[$i];
                if ($key === '') {
                    continue;
                }
                $assoc[$key] = isset($values[$i]) ? trim((string) $values[$i]) : '';
            }

            yield $rowNumber => $assoc;
        }
    }

    /**
     * @param  array<int, string|null>  $values
     */
    private function isBlankRow(array $values): bool
    {
        foreach ($values as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }
}
