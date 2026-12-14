<?php

namespace App\Domain\Agency\Move\Import;

use Carbon\Carbon;

/** Turning what old systems write into clean values (Sprint 34.2). */
final class Values
{
    /**
     * A date as Australians and their systems write it: 14/12/2026, 2026-12-14, 14 Dec 2026, or a
     * spreadsheet's day number. $order says which comes first in 3/2/2026 (see dateOrder()).
     */
    public static function date(?string $value, string $order = 'dmy'): ?Carbon
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        try {
            if (preg_match('/^\d{5}(\.\d+)?$/', $value) === 1 && (float) $value > 20000 && (float) $value < 80000) {
                return Carbon::create(1899, 12, 30, 0, 0, 0, 'Australia/Sydney')?->addDays((int) floor((float) $value));
            }
            if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})(?:[ T](\d{1,2}):(\d{2})(?::\d{2})?\s*([ap]m)?)?$#i', $value, $m) === 1) {
                if ($order === 'mdy') {
                    [$m[1], $m[2]] = [$m[2], $m[1]];
                }
                $year = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];
                $hour = isset($m[4]) && $m[4] !== '' ? (int) $m[4] : 0;
                if (isset($m[6]) && $m[6] !== '') {
                    $hour = $hour % 12 + (strtolower($m[6]) === 'pm' ? 12 : 0);
                }
                if (! checkdate((int) $m[2], (int) $m[1], $year)) {
                    return null;
                }

                return Carbon::create($year, (int) $m[2], (int) $m[1], $hour, isset($m[5]) && $m[5] !== '' ? (int) $m[5] : 0, 0, 'Australia/Sydney');
            }
            $date = Carbon::parse($value, 'Australia/Sydney');

            return $date->year > 1900 && $date->year < 2100 ? $date : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Which comes first in a column's dates like 3/2/2026: "dmy" (Australian), "mdy" (American),
     * "none" when no date is written that way, or null when every date could be read either way.
     *
     * @param  list<string>  $values
     */
    public static function dateOrder(array $values): ?string
    {
        $seen = false;
        $dayFirst = false;
        $monthFirst = false;
        foreach ($values as $value) {
            if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-]\d{2,4}#', trim($value), $m) !== 1) {
                continue;
            }
            $seen = true;
            $dayFirst = $dayFirst || (int) $m[1] > 12;
            $monthFirst = $monthFirst || (int) $m[2] > 12;
        }
        if ($dayFirst !== $monthFirst) {
            return $dayFirst ? 'dmy' : 'mdy';
        }

        return $seen ? null : 'none';
    }

    /** A whole-dollar amount from "$1,250,000", "1.25m" or "650k"; null for words like "Contact agent". */
    public static function money(?string $value): ?int
    {
        $value = strtolower(str_replace([',', ' ', '$'], '', trim((string) $value)));
        if (preg_match('/^(\d+(?:\.\d+)?)(m|k)?$/', $value, $m) !== 1) {
            return null;
        }
        $amount = (float) $m[1] * match ($m[2] ?? '') {
            'm' => 1_000_000, 'k' => 1_000, default => 1,
        };

        return $amount > 0 ? (int) round($amount) : null;
    }

    /**
     * What a column holds, worked out here from its values, so only the heading and this hint ever
     * leave Soldly when Claude helps match a column (never anyone's details).
     *
     * @param  list<string>  $values
     */
    public static function hint(array $values): string
    {
        $values = array_values(array_filter($values, fn (string $v) => $v !== ''));
        if ($values === []) {
            return 'empty';
        }
        $share = function (callable $test) use ($values): float {
            return count(array_filter($values, $test)) / count($values);
        };

        return match (true) {
            $share(fn ($v) => filter_var($v, FILTER_VALIDATE_EMAIL) !== false) > 0.6 => 'email addresses',
            $share(fn ($v) => preg_match('/^\+?[\d ()\-]{8,16}$/', $v) === 1 && preg_match('/^(\+?61|0)4/', preg_replace('/[^\d+]/', '', $v) ?? '') === 1) > 0.6 => 'mobile numbers',
            $share(fn ($v) => preg_match('/^\+?[\d ()\-]{8,16}$/', $v) === 1) > 0.6 => 'phone numbers',
            $share(fn ($v) => self::date($v) !== null && preg_match('/\d/', $v) === 1 && preg_match('/^\d{1,4}$/', $v) !== 1) > 0.6 => 'dates',
            $share(fn ($v) => preg_match('/^\$\s?[\d,]+/', $v) === 1) > 0.6 => 'dollar amounts',
            $share(fn ($v) => preg_match('/^\d{4}$/', $v) === 1) > 0.6 => 'four-digit numbers',
            $share(fn ($v) => is_numeric(str_replace(',', '', $v))) > 0.6 => 'numbers',
            $share(fn ($v) => in_array(strtolower($v), ['yes', 'no', 'y', 'n', 'true', 'false', '1', '0'], true)) > 0.6 => 'yes or no',
            $share(fn ($v) => mb_strlen($v) > 60) > 0.4 => 'long text',
            count(array_unique(array_map('strtolower', $values))) <= 6 && count($values) >= 10 => 'a few repeated words',
            default => 'short text',
        };
    }
}
