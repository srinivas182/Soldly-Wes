<?php

namespace App\Domain\Agency\Move\Import;

use InvalidArgumentException;

/**
 * Recognises every file an agency drops in, whatever its format, and turns it into rows Soldly
 * can read: CSV text for spreadsheets and contact cards, XML for REAXML (Sprint 34.2).
 */
final class FileClassifier
{
    /**
     * @return list<array{name: string, kind: string, format: string, data: string, problem: string|null}>
     */
    public function classify(string $name, string $bytes, int $depth = 0): array
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        try {
            if (XlsxReader::isXlsx($bytes) || $extension === 'xlsx') {
                $csv = XlsxReader::toCsv($bytes);

                return [$this->tabular($name, 'xlsx', $csv)];
            }
            if (str_starts_with($bytes, "PK\x03\x04") || $extension === 'zip') {
                if ($depth > 0) {
                    return [$this->problem($name, 'A ZIP inside a ZIP. Unzip it and add the files here.')];
                }
                $sources = [];
                foreach (ZipReader::files($bytes) as $file) {
                    array_push($sources, ...$this->classify($file['name'], $file['bytes'], 1));
                }

                return $sources === [] ? [$this->problem($name, 'The ZIP was empty.')] : $sources;
            }
            if (in_array($extension, ['xls', 'numbers', 'ods'], true) || str_starts_with($bytes, "\xD0\xCF\x11\xE0")) {
                return [$this->problem($name, 'An older spreadsheet format. Open it and save it as Excel (.xlsx) or CSV, then add it again.')];
            }
            if (in_array($extension, ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'], true)) {
                return [$this->problem($name, 'Not a data file. We need the export (CSV, Excel, REAXML or contact cards).')];
            }
            if (VcardReader::isVcard($bytes) || $extension === 'vcf') {
                return [['name' => $name, 'kind' => 'contacts', 'format' => 'vcard', 'data' => VcardReader::toCsv($bytes), 'problem' => null]];
            }
            $start = ltrim(substr($bytes, 0, 2000), "\xEF\xBB\xBF \t\r\n");
            if (str_starts_with($start, '<')) {
                return str_contains($start, '<propertyList')
                    ? [['name' => $name, 'kind' => 'listings', 'format' => 'reaxml', 'data' => $bytes, 'problem' => null]]
                    : [$this->problem($name, 'An XML file we don\'t recognise. For listings, ask for the REAXML (realestate.com.au) export.')];
            }

            return [$this->tabular($name, 'csv', $bytes)];
        } catch (InvalidArgumentException $e) {
            return [$this->problem($name, $e->getMessage())];
        }
    }

    /** @return array{name: string, kind: string, format: string, data: string, problem: string|null} */
    private function tabular(string $name, string $format, string $csv): array
    {
        [$headers] = Csv::read($csv);
        if (count(array_filter($headers, fn ($h) => $h !== '')) < 2) {
            return $this->problem($name, 'We couldn\'t find column names in the first row.');
        }

        return ['name' => $name, 'kind' => $this->kind($name, $headers), 'format' => $format, 'data' => $csv, 'problem' => null];
    }

    /**
     * Which kind of file, from its column names and its name.
     *
     * @param  list<string>  $headers
     */
    public function kind(string $name, array $headers): string
    {
        $keys = array_map(fn ($h) => Csv::key($h), $headers);
        $has = function (string $kind, string $field) use ($keys): bool {
            return array_intersect($keys, Fields::for($kind)[$field] ?? []) !== [];
        };
        $score = fn (string $kind): int => count(array_filter(array_keys(Fields::for($kind)), fn ($f) => $has($kind, $f)));
        $file = strtolower($name);

        $listings = ($has('listings', 'suburb') || $has('listings', 'address')) && ($has('listings', 'bedrooms') || $has('listings', 'price') || $has('listings', 'sold_price') || $has('listings', 'property_type') || $has('listings', 'status')) && $score('listings') >= 3;
        $notes = $has('notes', 'note') && $has('notes', 'date') && ($has('notes', 'email') || $has('notes', 'mobile') || $has('notes', 'name')) && count($headers) <= 12
            && ! $has('contacts', 'marketing') && ! $has('contacts', 'tags');
        $contacts = $has('contacts', 'email') || $has('contacts', 'mobile');

        $person = $has('open_homes', 'email') || $has('open_homes', 'mobile') || $has('open_homes', 'name') || $has('open_homes', 'first_name');
        $home = $has('open_homes', 'address');
        $attendance = $person && $home && ($has('open_homes', 'interest') || array_filter($keys, fn ($k) => preg_match('/attend|inspection|open home|check/', $k) === 1) !== []);
        $enquiry = $person && $home && $has('enquiries', 'message') && ! $has('listings', 'bedrooms');

        return match (true) {
            preg_match('/open.?home|inspection|attend|\bofi\b/', $file) === 1 && $person && $home => 'open_homes',
            preg_match('/enquir|inquir|\bleads?\b/', $file) === 1 && $person && $home => 'enquiries',
            preg_match('/note|activit|histor|diary|timeline|interaction/', $file) === 1 && $has('notes', 'note') => 'notes',
            preg_match('/listing|propert|stock|sold|sales/', $file) === 1 && ($has('listings', 'suburb') || $has('listings', 'address')) => 'listings',
            preg_match('/contact|people|client|buyer|database|vendor/', $file) === 1 && $contacts => 'contacts',
            $listings => 'listings',
            $attendance => 'open_homes',
            $enquiry => 'enquiries',
            $notes => 'notes',
            $contacts => 'contacts',
            default => 'unknown',
        };
    }

    /** @return array{name: string, kind: string, format: string, data: string, problem: string|null} */
    private function problem(string $name, string $problem): array
    {
        return ['name' => $name, 'kind' => 'unreadable', 'format' => '', 'data' => '', 'problem' => $problem];
    }
}
