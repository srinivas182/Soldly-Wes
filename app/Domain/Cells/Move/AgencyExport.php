<?php

namespace App\Domain\Cells\Move;

use App\Domain\Cells\Cell;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Collects everything an agency owns, and the records those point to, for moving it to another cell
 * (Sprint 49.4).
 *
 * - Owned: the agency, every row with its agency_id, and rows that hang off those (media, offers, messages …),
 *   found through the foreign keys. Rows belonging to another agency are never included.
 * - Needed: rows the owned ones point to (people, suburbs, plans …). The new cell adds them when missing.
 *
 * Ids stay the same: every cell numbers its rows in its own range (soldly:cells:id-range).
 */
class AgencyExport
{
    private const CHUNK = 2000;

    /** @var array<string, array<string, array<string, mixed>>> owned rows by table and key */
    private array $owned = [];

    /** @var array<string, array<string, array<string, mixed>>> needed rows by table and key */
    private array $needed = [];

    public function __construct(private readonly SchemaGraph $schema) {}

    /**
     * @return array{manifest: array<string, mixed>, owned: array<string, list<array<string, mixed>>>, needed: array<string, list<array<string, mixed>>>}
     */
    public function collect(int $agencyId): array
    {
        $this->owned = $this->needed = [];
        if (! DB::table('agencies')->where('id', $agencyId)->exists()) {
            throw new RuntimeException("Agency {$agencyId} is not in this cell.");
        }
        $this->add($this->owned, 'agencies', DB::table('agencies')->where('id', $agencyId)->get()->all());
        foreach ($this->schema->tables() as $table) {
            if ($table !== 'agencies' && $this->schema->hasColumn($table, 'agency_id')) {
                $this->add($this->owned, $table, DB::table($table)->where('agency_id', $agencyId)->get()->all());
            }
        }

        // Rows hanging off owned rows, until nothing new turns up.
        do {
            $found = 0;
            foreach ($this->schema->keys() as $k) {
                if ($k['parent'] === 'users' || $k['table'] === 'agencies' || ! isset($this->owned[$k['parent']])) {
                    continue;
                }
                $values = $this->values($this->owned[$k['parent']], $k['parent_column']);
                foreach (array_chunk($values, self::CHUNK) as $chunk) {
                    $query = DB::table($k['table'])->whereIn($k['column'], $chunk);
                    if ($this->schema->hasColumn($k['table'], 'agency_id')) {
                        $query->where(fn ($q) => $q->whereNull('agency_id')->orWhere('agency_id', $agencyId));
                    }
                    $found += $this->add($this->owned, $k['table'], $query->get()->all());
                }
            }
        } while ($found > 0);

        // Records the owned rows point to, and what those point to.
        do {
            $found = 0;
            foreach ($this->schema->keys() as $k) {
                $values = array_merge(
                    $this->values($this->owned[$k['table']] ?? [], $k['column']),
                    $this->values($this->needed[$k['table']] ?? [], $k['column']),
                );
                $values = array_values(array_diff($values, $this->values($this->owned[$k['parent']] ?? [], $k['parent_column']), $this->values($this->needed[$k['parent']] ?? [], $k['parent_column'])));
                foreach (array_chunk($values, self::CHUNK) as $chunk) {
                    $found += $this->add($this->needed, $k['parent'], needed: true, rows: DB::table($k['parent'])->whereIn($k['parent_column'], $chunk)->get()->all());
                }
            }
        } while ($found > 0);

        $owned = array_map(fn ($rows) => array_values($rows), $this->owned);
        $needed = array_map(fn ($rows) => array_values($rows), $this->needed);

        return [
            'manifest' => [
                'agency_id' => $agencyId,
                'from_cell' => Cell::id(),
                'made_at' => now()->toIso8601String(),
                'tables' => array_map(fn ($rows) => ['rows' => count($rows), 'checksum' => self::checksum($rows)], $owned),
                'files' => $this->files($owned),
            ],
            'owned' => $owned,
            'needed' => $needed,
        ];
    }

    /**
     * A checksum of rows that doesn't depend on their order.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function checksum(array $rows): string
    {
        $lines = array_map(fn ($row) => json_encode(self::normalise($row), JSON_THROW_ON_ERROR), $rows);
        sort($lines);

        return hash('sha256', implode("\n", $lines));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function normalise(array $row): array
    {
        ksort($row);
        foreach ($row as $column => $value) {
            if (is_resource($value)) {
                $row[$column] = ['__bytes' => base64_encode((string) stream_get_contents($value))];
            } elseif (is_bool($value) || is_int($value) || is_float($value)) {
                $row[$column] = (string) (is_bool($value) ? (int) $value : $value);
            }
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function key(array $row): string
    {
        return array_key_exists('id', $row) ? (string) $row['id'] : hash('sha256', json_encode(self::normalise($row), JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, array<string, array<string, mixed>>>  $set
     * @param  array<int, object>  $rows
     */
    private function add(array &$set, string $table, array $rows, bool $needed = false): int
    {
        $added = 0;
        foreach ($rows as $row) {
            $row = self::normalise((array) $row);
            $key = self::key($row);
            if (! isset($set[$table][$key]) && ! ($needed && isset($this->owned[$table][$key]))) {
                $set[$table][$key] = $row;
                $added++;
            }
        }

        return $added;
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     * @return list<string>
     */
    private function values(array $rows, string $column): array
    {
        $values = [];
        foreach ($rows as $row) {
            if (isset($row[$column]) && is_scalar($row[$column])) {
                $values[(string) $row[$column]] = true;
            }
        }

        return array_map('strval', array_keys($values));
    }

    /**
     * Stored files the owned rows refer to (columns named path, *_path), to copy with them.
     *
     * @param  array<string, list<array<string, mixed>>>  $owned
     * @return list<string>
     */
    private function files(array $owned): array
    {
        $files = [];
        foreach ($owned as $rows) {
            foreach ($rows as $row) {
                foreach ($row as $column => $value) {
                    if (($column === 'path' || str_ends_with((string) $column, '_path')) && is_string($value) && $value !== '' && ! str_contains($value, '://')) {
                        $files[$value] = true;
                    }
                }
            }
        }

        return array_map('strval', array_keys($files));
    }
}
