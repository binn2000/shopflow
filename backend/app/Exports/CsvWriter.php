<?php

namespace App\Exports;

use App\Models\Store;
use App\Reports\ReportPeriod;
use RuntimeException;

/**
 * Writes an ExportSource to a CSV file on local disk, row by row (flat memory).
 *
 * - UTF-8 with a BOM so Excel opens Vietnamese text correctly.
 * - Text cells that start with = + - @ tab or CR are prefixed with an apostrophe, so a customer or
 *   product name cannot run as a spreadsheet formula (CSV injection). Numbers are written as numbers.
 * - Stops with ExportTooLargeException as soon as the row limit is exceeded; the caller deletes the file.
 */
final class CsvWriter
{
    /** @return int number of data rows written */
    public function write(ExportSource $source, Store $store, ?ReportPeriod $period, string $path, int $maxRows): int
    {
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Cannot open the export file for writing.');
        }

        try {
            fwrite($handle, "\xEF\xBB\xBF");
            $this->line($handle, $source->headers());

            $rows = 0;
            foreach ($source->rows($store, $period) as $row) {
                if (++$rows > $maxRows) {
                    throw new ExportTooLargeException($maxRows);
                }
                $this->line($handle, $row);
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    public static function safe(int|string|null $cell): int|string
    {
        if ($cell === null) {
            return '';
        }
        if (is_int($cell)) {
            return $cell;
        }

        return $cell !== '' && str_contains("=+-@\t\r", $cell[0]) ? "'".$cell : $cell;
    }

    /**
     * @param  resource  $handle
     * @param  list<int|string|null>  $cells
     */
    private function line($handle, array $cells): void
    {
        // Explicit enclosure/escape: PHP 8.4+ deprecates relying on the default escape character.
        fputcsv($handle, array_map(self::safe(...), $cells), ',', '"', '', "\n");
    }
}
