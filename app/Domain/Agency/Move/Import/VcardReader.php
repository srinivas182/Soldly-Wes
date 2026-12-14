<?php

namespace App\Domain\Agency\Move\Import;

/** Contact cards (.vcf), as phones and Outlook export them, turned into contact rows (Sprint 34.2). */
final class VcardReader
{
    public static function isVcard(string $bytes): bool
    {
        return preg_match('/^\s*BEGIN:VCARD/i', substr($bytes, 0, 200)) === 1;
    }

    public static function toCsv(string $bytes): string
    {
        $text = preg_replace("/\r?\n[ \t]/", '', str_replace("\r\n", "\n", $bytes)) ?? $bytes; // unfold long lines
        $rows = [];
        foreach (preg_split('/^END:VCARD\s*$/mi', $text) ?: [] as $card) {
            if (stripos($card, 'BEGIN:VCARD') === false) {
                continue;
            }
            $name = $email = $mobile = $phone = $address = $note = '';
            foreach (explode("\n", $card) as $line) {
                if (! str_contains($line, ':')) {
                    continue;
                }
                [$key, $value] = explode(':', $line, 2);
                $params = strtoupper($key);
                $value = trim(str_replace(['\\n', '\\,', '\;'], [' ', ',', ';'], $value));
                $prop = explode(';', $params)[0];
                $prop = str_contains($prop, '.') ? substr($prop, strrpos($prop, '.') + 1) : $prop;
                match (true) {
                    $prop === 'FN' => $name = $value,
                    $prop === 'N' && $name === '' => $name = trim(implode(' ', array_reverse(array_slice(explode(';', $value), 0, 2)))),
                    $prop === 'EMAIL' && $email === '' => $email = $value,
                    $prop === 'TEL' && (str_contains($params, 'CELL') || preg_match('/^(\+?61|0)\s?4/', $value) === 1) && $mobile === '' => $mobile = $value,
                    $prop === 'TEL' && $phone === '' => $phone = $value,
                    $prop === 'ADR' && $address === '' => $address = trim(implode(', ', array_filter(array_map('trim', explode(';', $value))))),
                    $prop === 'NOTE' => $note = $value,
                    default => null,
                };
            }
            $rows[] = [$name, $email, $mobile, $phone, $address, $note];
        }

        return Csv::write(['Name', 'Email', 'Mobile', 'Home phone', 'Address', 'Notes'], $rows);
    }
}
