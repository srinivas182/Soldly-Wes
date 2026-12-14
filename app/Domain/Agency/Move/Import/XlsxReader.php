<?php

namespace App\Domain\Agency\Move\Import;

use InvalidArgumentException;
use XMLReader;
use ZipArchive;

/**
 * Reads the first sheet of an Excel (.xlsx) file into rows: values only, formulas are never run
 * (their last saved result is used). No library needed: an .xlsx is XML inside a ZIP (Sprint 34.2).
 */
final class XlsxReader
{
    public static function isXlsx(string $bytes): bool
    {
        return str_starts_with($bytes, "PK\x03\x04") && str_contains(substr($bytes, 0, 4000).substr($bytes, -20000), 'xl/');
    }

    /** The first sheet as CSV text. */
    public static function toCsv(string $bytes): string
    {
        $rows = ZipReader::open($bytes, function (ZipArchive $zip): array {
            $sheet = self::firstSheet($zip);
            if ($sheet === null) {
                throw new InvalidArgumentException('That Excel file has no sheets we can read. Save it as .xlsx or .csv and try again.');
            }
            foreach ([$sheet, 'xl/sharedStrings.xml'] as $entry) {
                $stat = $zip->statName($entry);
                if ($stat !== false && (int) $stat['size'] > ZipReader::MAX_FILE_BYTES) {
                    throw new InvalidArgumentException('That Excel file is too large. Export it in parts.');
                }
            }
            $strings = self::sharedStrings((string) $zip->getFromName('xl/sharedStrings.xml'));

            return self::rows((string) $zip->getFromName($sheet), $strings);
        });
        if ($rows === []) {
            return '';
        }
        $width = max(array_map('count', $rows));
        $rows = array_map(fn (array $r) => array_pad($r, $width, ''), $rows);
        $headers = array_shift($rows);

        return Csv::write($headers, $rows);
    }

    private static function firstSheet(ZipArchive $zip): ?string
    {
        if ($zip->statName('xl/worksheets/sheet1.xml') !== false) {
            return 'xl/worksheets/sheet1.xml';
        }
        $sheets = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name) === 1) {
                $sheets[] = $name;
            }
        }
        natsort($sheets);

        return array_values($sheets)[0] ?? null;
    }

    /** @return list<string> */
    private static function sharedStrings(string $xml): array
    {
        if ($xml === '') {
            return [];
        }
        $reader = self::reader($xml);
        $strings = [];
        $current = null;
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                $current = '';
            } elseif ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 't' && $current !== null) {
                $current .= $reader->readString();
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'si') {
                $strings[] = (string) $current;
                $current = null;
            }
        }
        $reader->close();

        return $strings;
    }

    /**
     * @param  list<string>  $strings
     * @return list<list<string>>
     */
    private static function rows(string $xml, array $strings): array
    {
        $reader = self::reader($xml);
        $rows = [];
        $row = null;
        $column = 0;
        $type = '';
        $value = '';
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                switch ($reader->localName) {
                    case 'row':
                        $row = [];
                        $column = 0;
                        if ($reader->isEmptyElement) {
                            $rows[] = [];
                            $row = null;
                        }
                        break;
                    case 'c':
                        $ref = (string) $reader->getAttribute('r');
                        $column = $ref !== '' ? self::column($ref) : $column;
                        $type = (string) $reader->getAttribute('t');
                        $value = '';
                        if ($reader->isEmptyElement && $row !== null) {
                            $column++;
                        }
                        break;
                    case 'v':
                    case 't':
                        $value .= $reader->readString();
                        break;
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->localName === 'c' && $row !== null) {
                    $text = match ($type) {
                        's' => $strings[(int) $value] ?? '',
                        'b' => $value === '1' ? 'Yes' : 'No',
                        default => $value,
                    };
                    $row = array_pad($row, $column, '');
                    $row[$column] = trim($text);
                    $column++;
                } elseif ($reader->localName === 'row' && $row !== null) {
                    $rows[] = array_values($row);
                    $row = null;
                    if (count($rows) > Csv::MAX_ROWS + 1) {
                        throw new InvalidArgumentException('This file has more than 20,000 rows. Export it in parts.');
                    }
                }
            }
        }
        $reader->close();
        while ($rows !== [] && implode('', end($rows)) === '') {
            array_pop($rows);
        }

        return $rows;
    }

    /** "C7" → 2. */
    private static function column(string $ref): int
    {
        $letters = preg_replace('/\d+/', '', strtoupper($ref)) ?? '';
        $n = 0;
        foreach (str_split($letters) as $letter) {
            $n = $n * 26 + (ord($letter) - 64);
        }

        return max(0, $n - 1);
    }

    private static function reader(string $xml): XMLReader
    {
        if (preg_match('/<!(DOCTYPE|ENTITY)/i', substr($xml, 0, 2000)) === 1) {
            throw new InvalidArgumentException('That Excel file contains something we do not accept. Save it again as .xlsx or .csv.');
        }
        $reader = new XMLReader;
        if ($reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT) === false) {
            throw new InvalidArgumentException('We could not read that Excel file. Save it as .csv and try again.');
        }

        return $reader;
    }
}
