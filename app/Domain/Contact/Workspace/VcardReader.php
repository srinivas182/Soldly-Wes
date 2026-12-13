<?php

namespace App\Domain\Contact\Workspace;

use Illuminate\Validation\ValidationException;

/**
 * Contacts exported from a phone (vCard, .vcf), turned into the CSV the contact import reads
 * (Sprint 33.1), so phone contacts get the same dry run, merging, consent rules and undo.
 */
class VcardReader
{
    public const MAX = 5000;

    /** @throws ValidationException */
    public function toCsv(string $vcf): string
    {
        $vcf = preg_replace("/\r\n[ \t]|\n[ \t]/", '', str_replace("\r\n", "\n", $vcf)) ?? $vcf; // unfold long lines
        if (! str_contains(strtoupper($vcf), 'BEGIN:VCARD')) {
            throw ValidationException::withMessages(['file' => 'That isn’t a contacts file (vCard). Export your contacts from your phone as .vcf.']);
        }
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw ValidationException::withMessages(['file' => 'We could not read that file.']);
        }
        fputcsv($out, ['Name', 'Email', 'Mobile', 'Other phone', 'Address', 'Tags', 'Notes'], ',', '"', '');
        $count = 0;
        foreach (preg_split('/BEGIN:VCARD/i', $vcf) ?: [] as $card) {
            if (stripos($card, 'END:VCARD') === false) {
                continue;
            }
            $row = ['name' => null, 'email' => null, 'mobile' => null, 'phone' => null, 'address' => null, 'tags' => null, 'notes' => null, 'n' => null];
            foreach (explode("\n", $card) as $line) {
                if (! str_contains($line, ':')) {
                    continue;
                }
                [$key, $value] = explode(':', $line, 2);
                $params = strtoupper($key);
                $name = explode(';', $params)[0];
                $name = str_contains($name, '.') ? substr($name, (int) strrpos($name, '.') + 1) : $name; // item1.EMAIL
                $value = trim(str_replace(['\\n', '\\,', '\;'], [' ', ',', ';'], $value));
                if ($value === '') {
                    continue;
                }
                match ($name) {
                    'FN' => $row['name'] ??= $value,
                    'N' => $row['n'] ??= trim(implode(' ', array_filter([explode(';', $value)[1] ?? '', explode(';', $value)[0]]))),
                    'EMAIL' => $row['email'] ??= $value,
                    'TEL' => str_contains($params, 'CELL') || preg_match('/^(\+?61\s?4|04)/', preg_replace('/[\s()-]/', '', $value) ?? '') === 1
                        ? ($row['mobile'] ??= $value) : ($row['phone'] ??= $value),
                    'ADR' => $row['address'] ??= trim(preg_replace('/\s+/', ' ', implode(' ', array_filter(explode(';', $value)))) ?? ''),
                    'CATEGORIES' => $row['tags'] ??= str_replace(',', ';', $value),
                    'NOTE' => $row['notes'] ??= $value,
                    default => null,
                };
            }
            if ($row['email'] === null && $row['mobile'] === null && $row['phone'] !== null) {
                [$row['mobile'], $row['phone']] = [$row['phone'], null]; // the only number is the one to use
            }
            fputcsv($out, [$row['name'] ?? $row['n'], $row['email'], $row['mobile'], $row['phone'], $row['address'], $row['tags'], $row['notes']], ',', '"', '');
            if (++$count > self::MAX) {
                throw ValidationException::withMessages(['file' => 'The file has more than 5,000 contacts. Split it and import each part.']);
            }
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        if ($count === 0) {
            throw ValidationException::withMessages(['file' => 'We found no contacts in that file.']);
        }

        return $csv;
    }
}
