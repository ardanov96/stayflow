<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Domain;

use RuntimeException;

/**
 * Pure RFC 4180 CSV exporter with spreadsheet formula-injection neutralization (task P2-14).
 *
 * Any non-numeric string cell whose first character is `=`, `+`, `-`, `@`, `\t`, or `\r`
 * is prefixed with a single quote (`'`) so Excel / LibreOffice / Google Sheets never
 * execute untrusted guest names, reasons, or notes as formulas. Pure numeric strings
 * (e.g. `-500000`, `75.00`) and integers remain unprefixed so spreadsheets keep numeric types.
 */
final class CsvReportExporter
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<scalar|null>>  $rows
     */
    public static function export(array $headers, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new RuntimeException('Unable to open temporary stream for CSV export.');
        }

        fputcsv($handle, $headers, ',', '"', '');

        foreach ($rows as $row) {
            $sanitized = array_map(
                static fn (bool|float|int|string|null $cell): string => self::sanitizeCell($cell),
                $row,
            );
            fputcsv($handle, $sanitized, ',', '"', '');
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv === false ? '' : $csv;
    }

    public static function sanitizeCell(bool|float|int|string|null $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        $text = (string) $value;

        if ($text === '') {
            return '';
        }

        // Preserve pure numeric strings (e.g. "-500000", "75.00") while neutralizing
        // any formula-injection prefix (`=`, `+`, `-`, `@`, tab, CR).
        if (preg_match('/^-?\d+(?:\.\d+)?$/', $text) === 1) {
            return $text;
        }

        $first = $text[0];

        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }
}
