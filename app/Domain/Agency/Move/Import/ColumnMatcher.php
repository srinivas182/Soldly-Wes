<?php

namespace App\Domain\Agency\Move\Import;

use App\Domain\Ai\AiClient;
use Illuminate\Support\Facades\Log;

/**
 * Works out what each column holds (Sprint 34.2). Accuracy comes first: a column is "certain" only
 * when its name is a known one (or one the agency's old system is known to use) AND its values prove
 * it. Everything else, including every suggestion from Claude, waits for the agency to confirm.
 * Claude only ever sees column names and a hint of what they hold, never anyone's details.
 */
final class ColumnMatcher
{
    /** Kept on each record as written ("From Rex: Buyer budget: $650k"), rather than dropped. */
    public const KEEP = '__keep';

    private const STATES = ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

    public function __construct(private readonly AiClient $ai) {}

    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     * @return array{map: array<string, string|null>, status: array<string, string>, reasons: array<string, string>}
     *                                                                                                               status: certain, confirm, kept (kept as written), unmatched (listings: needs an answer), left_out, empty
     */
    public function match(string $vendor, string $kind, array $headers, array $rows, bool $askAi = true): array
    {
        $fields = Fields::for($kind);
        $verified = in_array($vendor, (array) config('imports.verified_vendors', []), true);
        $learned = ImportTemplate::query()->where('vendor', $vendor)->where('kind', $kind)
            ->whereIn('header', array_map(fn ($h) => Csv::key($h), $headers))->pluck('field', 'header')->all();
        $map = [];
        $status = [];
        $reasons = [];
        $taken = [];
        foreach ($headers as $i => $header) {
            $values = self::values($rows, $i);
            $key = Csv::key($header);
            $field = array_key_exists($key, $learned) ? $learned[$key] : null;
            if (! array_key_exists($key, $learned)) {
                foreach ($fields as $name => $names) {
                    if (in_array($key, $names, true)) {
                        $field = $name;
                        break;
                    }
                }
            }
            $field = $field !== null && isset($fields[$field]) && ! isset($taken[$field]) ? $field : null;
            if ($values === []) {
                [$map[$header], $status[$header]] = [$field, 'empty'];
                if ($field !== null) {
                    $taken[$field] = true;
                }

                continue;
            }
            if ($field === null) {
                // Contacts and notes keep it on the record as written; for listings the agency says what it is or leaves it out.
                [$map[$header], $status[$header]] = $kind === 'listings' ? [null, 'unmatched'] : [self::KEEP, 'kept'];

                continue;
            }
            $taken[$field] = true;
            $map[$header] = $field;
            $problem = $this->check($field, $values);
            if ($problem !== null) {
                [$status[$header], $reasons[$header]] = ['confirm', $problem];
            } elseif (! $verified) {
                [$status[$header], $reasons[$header]] = ['confirm', 'We haven\'t checked exports from this system yet, so please confirm.'];
            } else {
                $status[$header] = 'certain';
            }
        }

        $unclear = array_values(array_filter($headers, fn ($h) => in_array($status[$h], ['unmatched', 'kept'], true) && ! array_key_exists(Csv::key($h), $learned)));
        if ($askAi && $unclear !== [] && count($taken) < count($fields) && $this->ai->available()) {
            foreach ($this->askClaude($kind, $headers, $rows, $unclear, array_keys(array_diff_key($fields, $taken))) as $header => $field) {
                if (! isset($taken[$field])) {
                    $taken[$field] = true;
                    $map[$header] = $field;
                    $status[$header] = 'confirm';
                    $reasons[$header] = 'Suggested from the column name. Please confirm.';
                }
            }
        }

        return ['map' => $map, 'status' => $status, 'reasons' => $reasons];
    }

    /**
     * Whether a column's values prove it holds that field: null when they do, else why not.
     *
     * @param  list<string>  $values
     */
    public function check(string $field, array $values): ?string
    {
        $number = fn (string $v): bool => preg_match('/^\d+(\.\d+)?$/', trim($v)) === 1;
        // Certain only when every value agrees; the rest is shown with how many don't.
        $off = function (callable $test, string $what) use ($values): ?string {
            $bad = count(array_filter($values, fn (string $v) => ! $test($v)));

            return $bad === 0 ? null : $bad.' of '.count($values).' values here '.($bad === 1 ? 'is' : 'are').' not '.$what.'.';
        };

        return match ($field) {
            'email', 'agent_email' => $off(fn ($v) => filter_var($v, FILTER_VALIDATE_EMAIL) !== false, 'an email address'),
            'mobile' => $off(fn ($v) => preg_match('/^(\+?61|0)?4\d{8}$/', preg_replace('/[^\d+]/', '', $v) ?? '') === 1, 'an Australian mobile'),
            'phone' => $off(fn ($v) => strlen(preg_replace('/\D/', '', $v) ?? '') >= 8, 'a phone number'),
            'created', 'sold_date', 'date' => $off(fn ($v) => Values::date($v) !== null, 'a date'),
            'bedrooms', 'bathrooms', 'cars' => $off($number, 'a number'),
            'postcode' => $off(fn ($v) => preg_match('/^\d{4}$/', $v) === 1, 'a postcode'),
            'state' => $off(fn ($v) => in_array(strtoupper($v), self::STATES, true), 'an Australian state'),
            'sold_price', 'rent' => $off(fn ($v) => Values::money($v) !== null, 'an amount'),
            'marketing' => $off(fn ($v) => in_array(strtolower(trim($v)), ['yes', 'no', 'y', 'n', 'true', 'false', '1', '0', 'subscribed', 'unsubscribed', 'opted in', 'opted out'], true), 'a clear yes or no'),
            'name', 'first_name', 'last_name' => $off(fn ($v) => filter_var($v, FILTER_VALIDATE_EMAIL) === false && preg_match('/^[\d\s+()\-]+$/', $v) !== 1, 'a name'),
            default => null,
        };
    }

    /**
     * Remember what this system's columns hold. Only what the agency confirmed is learned: a
     * correction replaces what was known; a finished import adds what was confirmed.
     *
     * @param  array<string, string|null>  $map
     */
    public function learn(string $vendor, string $kind, array $map, bool $correction): void
    {
        if ($vendor === 'other') {
            return; // "another system" covers many; nothing reliable to learn
        }
        foreach ($map as $header => $field) {
            $key = mb_substr(Csv::key((string) $header), 0, 120);
            if ($key === '' || $field === self::KEEP) {
                continue;
            }
            $template = ImportTemplate::query()->firstOrNew(['vendor' => $vendor, 'kind' => $kind, 'header' => $key]);
            if (! $template->exists) {
                $template->fill(['field' => $field, 'uses' => 1])->save();
            } elseif ($template->field === $field) {
                $template->increment('uses');
            } elseif ($correction) {
                $template->fill(['field' => $field, 'uses' => 1])->save();
            }
        }
    }

    /**
     * The non-empty values of one column.
     *
     * @param  list<list<string>>  $rows
     * @return list<string>
     */
    public static function values(array $rows, int $index): array
    {
        $values = [];
        foreach ($rows as $row) {
            $value = trim((string) ($row[$index] ?? ''));
            if ($value !== '') {
                $values[] = $value;
            }
        }

        return $values;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     * @param  list<string>  $unclear
     * @param  list<string>  $open
     * @return array<string, string>
     */
    private function askClaude(string $kind, array $headers, array $rows, array $unclear, array $open): array
    {
        $columns = [];
        foreach ($unclear as $header) {
            $index = array_search($header, $headers, true);
            $columns[] = ['column' => mb_substr($header, 0, 80), 'holds' => Values::hint($index === false ? [] : array_slice(self::values($rows, $index), 0, 200))];
        }
        $fields = array_map(fn (string $f) => ['field' => $f, 'meaning' => Fields::LABELS[$f] ?? $f], $open);
        try {
            $result = $this->ai->complete((string) config('ai.models.checker'),
                'You match spreadsheet columns exported from an Australian real estate CRM to the fields of a new system. '
                .'You get only column names and a description of what each holds. Answer with JSON only: an object whose keys are column names '
                .'and whose values are a field name from the list, or null when unsure. Never use a field twice. Prefer null to a guess.',
                [['type' => 'text', 'text' => json_encode(['file_holds' => $kind, 'columns' => $columns, 'fields' => $fields], JSON_UNESCAPED_UNICODE) ?: '']], 600);
            $answer = $result->json();
        } catch (\Throwable $e) {
            Log::info('Import column help unavailable: '.$e->getMessage());

            return [];
        }
        $matched = [];
        foreach ($unclear as $header) {
            $field = $answer[mb_substr($header, 0, 80)] ?? null;
            if (is_string($field) && in_array($field, $open, true) && ! in_array($field, $matched, true)) {
                $matched[$header] = $field;
            }
        }

        return $matched;
    }
}
