<?php

namespace App\Domain\Contact;

/** Australian phone numbers in E.164 (+61…), so the same mobile always matches. */
final class Phone
{
    public static function normalise(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $digits = preg_replace('/[^0-9+]/', '', $phone) ?? '';
        if ($digits === '' || strlen(ltrim($digits, '+')) < 8) {
            return null;
        }
        if (str_starts_with($digits, '+')) {
            return '+'.ltrim($digits, '+');
        }
        if (str_starts_with($digits, '0061')) {
            return '+61'.substr($digits, 4);
        }
        if (str_starts_with($digits, '61') && strlen($digits) === 11) {
            return '+'.$digits;
        }
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '+61'.substr($digits, 1);
        }
        if (strlen($digits) === 9 && str_starts_with($digits, '4')) {
            return '+61'.$digits;
        }

        return $digits;
    }

    public static function isMobile(?string $e164): bool
    {
        return $e164 !== null && preg_match('/^\+614\d{8}$/', $e164) === 1;
    }

    /** 0412 345 678 for people to read. */
    public static function display(?string $e164): ?string
    {
        if ($e164 === null) {
            return null;
        }
        if (preg_match('/^\+61(4\d{2})(\d{3})(\d{3})$/', $e164, $m) === 1) {
            return "0{$m[1]} {$m[2]} {$m[3]}";
        }
        if (preg_match('/^\+61(\d)(\d{4})(\d{4})$/', $e164, $m) === 1) {
            return "(0{$m[1]}) {$m[2]} {$m[3]}";
        }

        return $e164;
    }
}
