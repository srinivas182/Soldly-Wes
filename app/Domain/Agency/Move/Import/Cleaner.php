<?php

namespace App\Domain\Agency\Move\Import;

use App\Domain\Contact\Import\ContactImports;
use App\Domain\Contact\Phone;
use Carbon\Carbon;

/**
 * Cleans a file's rows for the importers, and never throws a value away (Sprint 34.2): dates read
 * the way the file writes them, a number that isn't a mobile moves to "other phone", and anything
 * that can't be cleaned or wasn't matched is kept on the record as written. Every change is listed.
 */
final class Cleaner
{
    public const MAX_LISTED = 200;

    /**
     * Contacts, with the columns named the way the contact importer reads them.
     *
     * @param  list<string>  $headers
     * @param  array<int, list<string>>  $rows
     * @param  array<string, string|null>  $map
     * @return array{csv: string, changes: list<array{row: int, column: string, value: string, change: string}>, left_out: list<array{row: int, who: string}>}
     */
    public function contacts(array $headers, array $rows, array $map, string $order, string $from): array
    {
        $fields = array_values(array_unique(array_filter($map, fn ($f) => $f !== null && $f !== ColumnMatcher::KEEP)));
        $out = array_values(array_unique([...$fields, 'phone', 'notes']));
        $changes = [];
        $clean = [];
        $leftOut = [];
        foreach ($rows as $r => $row) {
            $v = array_fill_keys($out, '');
            $kept = [];
            foreach ($headers as $i => $header) {
                $field = $map[$header] ?? null;
                $value = trim((string) ($row[$i] ?? ''));
                if ($value === '' || $field === null) {
                    continue;
                }
                if ($field === ColumnMatcher::KEEP) {
                    $kept[] = $header.': '.$value;

                    continue;
                }
                $v[$field] = $value;
            }
            if (($v['email'] ?? '') !== '') {
                if (filter_var($v['email'], FILTER_VALIDATE_EMAIL) === false) {
                    $kept[] = 'Email as written: '.$v['email'];
                    $this->note($changes, $r, 'Email', $v['email'], 'Not a valid email, kept in the notes');
                    $v['email'] = '';
                }
            }
            if (($v['mobile'] ?? '') !== '') {
                $mobile = Phone::normalise($v['mobile']);
                if ($mobile === null || ! str_starts_with($mobile, '+614')) {
                    if ($v['phone'] === '') {
                        $v['phone'] = $v['mobile'];
                        $this->note($changes, $r, 'Mobile', $v['mobile'], 'Not a mobile, saved as the other phone');
                    } else {
                        $kept[] = 'Mobile as written: '.$v['mobile'];
                        $this->note($changes, $r, 'Mobile', $v['mobile'], 'Not a mobile, kept in the notes');
                    }
                    $v['mobile'] = '';
                }
            }
            if (($v['marketing'] ?? '') !== '' && ! in_array(strtolower($v['marketing']), ['yes', 'no', 'y', 'n', 'true', 'false', '1', '0', 'subscribed', 'unsubscribed', 'opted in', 'opted out', 'opt in', 'opt out'], true)) {
                $kept[] = 'Marketing as written: '.$v['marketing'];
                $this->note($changes, $r, 'Marketing', $v['marketing'], 'Not a clear yes, so no marketing consent is recorded');
                $v['marketing'] = '';
            }
            if (($v['created'] ?? '') !== '') {
                $date = Values::date($v['created'], $order);
                if ($date === null) {
                    $kept[] = 'Date added as written: '.$v['created'];
                    $this->note($changes, $r, 'Date added', $v['created'], 'Not a date, kept in the notes');
                    $v['created'] = '';
                } else {
                    $v['created'] = $date->toDateString();
                }
            }
            if (($v['email'] ?? '') === '' && ($v['mobile'] ?? '') === '') {
                $who = trim(($v['name'] ?? '') !== '' ? $v['name'] : ($v['first_name'] ?? '').' '.($v['last_name'] ?? ''));
                $leftOut[] = ['row' => $r + 2, 'who' => $who !== '' ? $who : '(no name)'];
            }
            if ($kept !== []) {
                $v['notes'] = trim($v['notes']."\nFrom ".$from.":\n".implode("\n", $kept));
            }
            $clean[] = array_values($v);
        }

        return ['csv' => Csv::write(array_map(fn (string $f) => ContactImports::FIELDS[$f][0], $out), $clean), 'changes' => $changes, 'left_out' => $leftOut];
    }

    /**
     * Listings: dates read the way the file writes them.
     *
     * @param  list<string>  $headers
     * @param  array<int, list<string>>  $rows
     * @param  array<string, string|null>  $map
     * @return array<int, list<string>>
     */
    public function listings(array $headers, array $rows, array $map, string $order): array
    {
        $at = array_search('sold_date', $map, true);
        $index = $at === false ? false : array_search($at, $headers, true);
        if ($index === false) {
            return $rows;
        }

        return array_map(function (array $row) use ($index, $order): array {
            $date = Values::date($row[$index] ?? null, $order);
            if ($date !== null) {
                $row[$index] = $date->toDateString();
            }

            return array_values($row);
        }, $rows);
    }

    /**
     * List one change (the first 200 are shown).
     *
     * @param  list<array{row: int, column: string, value: string, change: string}>  $changes
     */
    public function note(array &$changes, int $r, string $column, string $value, string $change): void
    {
        if (count($changes) < self::MAX_LISTED) {
            $changes[] = ['row' => $r + 2, 'column' => $column, 'value' => mb_substr($value, 0, 120), 'change' => $change];
        }
    }

    /**
     * One note row, cleaned; columns kept as written go at the end of the note.
     *
     * @param  list<string>  $headers
     * @param  list<string>  $row
     * @param  array<string, string|null>  $map
     * @return array{note: string|null, email: string|null, mobile: string|null, name: string|null, date: Carbon|null, type: string, agent: string|null}
     */
    public function noteRow(array $headers, array $row, array $map, string $order): array
    {
        $v = [];
        $kept = [];
        foreach ($headers as $i => $header) {
            $field = $map[$header] ?? null;
            $value = trim((string) ($row[$i] ?? ''));
            if ($value === '' || $field === null) {
                continue;
            }
            if ($field === ColumnMatcher::KEEP) {
                $kept[] = $header.': '.$value;
            } elseif (! isset($v[$field])) {
                $v[$field] = $value;
            }
        }
        $email = isset($v['email']) && filter_var($v['email'], FILTER_VALIDATE_EMAIL) !== false ? mb_strtolower($v['email']) : null;
        $name = $v['name'] ?? (trim(($v['first_name'] ?? '').' '.($v['last_name'] ?? '')) ?: null);
        $date = Values::date($v['date'] ?? null, $order);
        if (isset($v['date']) && $date === null) {
            $kept[] = 'Date as written: '.$v['date'];
        }
        $note = isset($v['note']) ? trim($v['note'].($kept !== [] ? "\n".implode("\n", $kept) : '')) : null;
        $type = strtolower($v['type'] ?? '');

        return [
            'note' => $note !== null ? mb_substr($note, 0, 5000) : null,
            'email' => $email,
            'mobile' => Phone::normalise($v['mobile'] ?? null),
            'name' => $name !== null ? mb_substr($name, 0, 160) : null,
            'date' => $date,
            'type' => match (true) {
                preg_match('/call|phone/', $type) === 1 => 'call',
                preg_match('/sms|text/', $type) === 1 => 'sms',
                str_contains($type, 'email') => 'email',
                preg_match('/meet|appoint|inspect|apprais|open/', $type) === 1 => 'meeting',
                default => 'note',
            },
            'agent' => isset($v['agent']) ? mb_strtolower($v['agent']) : null,
        ];
    }

    /**
     * One open-home or enquiry row, cleaned, in the same shape as a note so the same exact matching
     * applies (Sprint 34.3). The home stays as written, for linking to a listing.
     *
     * @param  list<string>  $headers
     * @param  list<string>  $row
     * @param  array<string, string|null>  $map
     * @return array{note: string|null, email: string|null, mobile: string|null, name: string|null, date: Carbon|null, type: string, agent: string|null, address: string|null, interest: string|null}
     */
    public function historyRow(string $kind, array $headers, array $row, array $map, string $order): array
    {
        $v = [];
        $kept = [];
        foreach ($headers as $i => $header) {
            $field = $map[$header] ?? null;
            $value = trim((string) ($row[$i] ?? ''));
            if ($value === '' || $field === null) {
                continue;
            }
            if ($field === ColumnMatcher::KEEP) {
                $kept[] = $header.': '.$value;
            } elseif (! isset($v[$field])) {
                $v[$field] = $value;
            }
        }
        $email = isset($v['email']) && filter_var($v['email'], FILTER_VALIDATE_EMAIL) !== false ? mb_strtolower($v['email']) : null;
        $name = $v['name'] ?? (trim(($v['first_name'] ?? '').' '.($v['last_name'] ?? '')) ?: null);
        $date = Values::date($v['date'] ?? null, $order);
        $address = isset($v['address']) ? mb_substr($v['address'], 0, 200) : null;
        $interest = strtolower($v['interest'] ?? '');
        $interest = match (true) {
            preg_match('/\bhot\b|high|very/', $interest) === 1 => 'hot',
            preg_match('/\bwarm\b|medium|some/', $interest) === 1 => 'warm',
            preg_match('/\bcold\b|low|none|not/', $interest) === 1 => 'cold',
            default => null,
        };
        if (isset($v['interest']) && $interest === null) {
            $kept[] = 'Interest as written: '.$v['interest'];
        }
        if ($kind === 'open_homes') {
            $text = 'Came to the open home at '.($address ?? 'a home').'.'
                .($interest !== null ? ' Interest: '.$interest.'.' : '')
                .(isset($v['notes']) ? "\n".$v['notes'] : '');
        } else {
            $text = 'Enquired about '.($address ?? 'a home').(isset($v['source']) ? ' (via '.$v['source'].')' : '').'.'
                .(isset($v['message']) ? "\n“".$v['message'].'”' : '');
        }
        if ($kept !== []) {
            $text .= "\n".implode("\n", $kept);
        }

        return [
            'note' => $address !== null && $date !== null ? mb_substr($text, 0, 5000) : null,
            'email' => $email,
            'mobile' => Phone::normalise($v['mobile'] ?? null),
            'name' => $name !== null ? mb_substr($name, 0, 160) : null,
            'date' => $date,
            'type' => $kind === 'open_homes' ? 'open_home' : 'enquiry',
            'agent' => null,
            'address' => $address,
            'interest' => $interest,
        ];
    }
}
