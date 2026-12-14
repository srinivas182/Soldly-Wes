<?php

namespace App\Domain\Agency\Move\Import;

use InvalidArgumentException;

/** Reading and writing the spreadsheets an import works with (Sprint 34.2). */
final class Csv
{
    public const MAX_ROWS = 20000;

    /**
     * Headers and rows of a CSV, whatever its delimiter, byte-order mark or encoding.
     *
     * @return array{0: list<string>, 1: list<list<string>>}
     */
    public static function read(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = (string) mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $first = strtok($csv, "\n") ?: '';
        $delimiter = (string) collect([',', ';', "\t", '|'])->sortByDesc(fn (string $d) => substr_count($first, $d))->first();
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new InvalidArgumentException('We could not read that file.');
        }
        fwrite($handle, $csv);
        rewind($handle);
        $headers = array_map(fn ($h) => trim((string) $h), fgetcsv($handle, null, $delimiter, '"', '') ?: []);
        $rows = [];
        while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            if ($row === [null] || implode('', array_map('strval', $row)) === '') {
                continue;
            }
            $rows[] = array_map(fn ($v) => trim((string) $v), $row);
            if (count($rows) > self::MAX_ROWS) {
                fclose($handle);
                throw new InvalidArgumentException('This file has more than 20,000 rows. Export it in parts.');
            }
        }
        fclose($handle);

        return [$headers, $rows];
    }

    /**
     * @param  list<string>  $headers
     * @param  array<int, list<string>>  $rows
     */
    public static function write(array $headers, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }
        fputcsv($handle, $headers, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($handle, $row, ',', '"', '');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * Rows whose values don't line up with the columns (a stray comma shifts everything after it),
     * as file row numbers. Trailing empty cells don't count.
     *
     * @param  list<string>  $headers
     * @param  array<int, list<string>>  $rows
     * @return list<int>
     */
    public static function misshapen(array $headers, array $rows): array
    {
        $width = count($headers);
        $bad = [];
        foreach ($rows as $i => $row) {
            while (count($row) > $width && end($row) === '') {
                array_pop($row);
            }
            if (count($row) > $width || (count($row) < $width && count($row) > 1)) {
                $bad[] = $i + 2;
            }
        }

        return $bad;
    }

    /** A heading in one form for matching: "Mobile_Phone" and "mobile phone" are the same. */
    public static function key(string $header): string
    {
        $header = strtolower(trim(preg_replace('/[_\-.:#\/()]+/', ' ', $header) ?? $header));

        return trim(preg_replace('/\s+/', ' ', $header) ?? $header);
    }
}
