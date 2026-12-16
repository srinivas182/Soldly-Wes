<?php

namespace App\Domain\Cells;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * HQ settings for every cell (Sprint 49.5). The home cell is where HQ changes pricing, plans, HQ packages and
 * platform settings; it sends them to every other cell, signed with the shared key. Other cells take them as
 * they are (same ids) and never edit them.
 */
class HqSync
{
    public function __construct(private readonly Directory $directory) {}

    /** @return array<string, list<array<string, mixed>>> */
    public function snapshot(): array
    {
        $data = [];
        foreach ((array) config('cell.hq_tables') as $table) {
            /** @var list<array<string, mixed>> $rows */
            $rows = array_values(DB::table((string) $table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
            $data[(string) $table] = $rows;
        }

        return $data;
    }

    public static function sign(string $body): string
    {
        $key = (string) config('cell.shared_key');
        if ($key === '') {
            throw new RuntimeException('CELL_SHARED_KEY is not set.');
        }

        return hash_hmac('sha256', $body, $key);
    }

    /**
     * Sends HQ settings to every other cell.
     *
     * @return array<string, string> result per cell
     */
    public function push(): array
    {
        if (Cell::id() !== Cell::home()) {
            throw new RuntimeException('HQ settings are sent from the home cell.');
        }
        $body = json_encode(['tables' => $this->snapshot()], JSON_THROW_ON_ERROR);
        $results = [];
        foreach (array_keys($this->directory->cells()) as $cell) {
            $cell = (string) $cell;
            if ($cell === Cell::id() || ($url = $this->directory->internalUrl($cell)) === null) {
                continue;
            }
            try {
                $response = Http::timeout(30)->withHeaders(['X-Cell-Signature' => self::sign($body)])
                    ->withBody($body, 'application/json')->post($url.'/internal/cells/hq');
                $results[$cell] = $response->successful() ? 'updated' : 'failed ('.$response->status().')';
            } catch (Throwable $e) {
                report($e);
                $results[$cell] = 'unreachable';
            }
        }

        return $results;
    }

    /**
     * Takes HQ settings from the home cell.
     *
     * @param  array<string, list<array<string, mixed>>>  $tables
     */
    public function receive(array $tables): int
    {
        $allowed = (array) config('cell.hq_tables');
        $count = 0;
        DB::transaction(function () use ($tables, $allowed, &$count): void {
            foreach ($tables as $table => $rows) {
                if (! in_array($table, $allowed, true) || $rows === []) {
                    continue;
                }
                $columns = array_keys($rows[0]);
                DB::table($table)->upsert($rows, ['id'], array_values(array_diff($columns, ['id'])));
                $count += count($rows);
            }
        });
        Cache::flush(); // settings and pricing are cached

        return $count;
    }

    /** Copies this cell's daily figures (Sprint 15A) to the directory, for the platform-wide totals. */
    public function reportFigures(int $days = 40): int
    {
        $rows = DB::table('platform_metrics')->where('day', '>=', now('Australia/Sydney')->subDays($days)->toDateString())->get();
        foreach ($rows as $row) {
            $figures = (array) $row;
            unset($figures['id'], $figures['created_at'], $figures['updated_at']);
            $this->directory->connection()->table('cell_metrics')->upsert(
                [['cell_id' => Cell::id(), 'day' => $row->day, 'figures' => json_encode($figures, JSON_THROW_ON_ERROR), 'updated_at' => now()]],
                ['cell_id', 'day'], ['figures', 'updated_at'],
            );
        }

        return $rows->count();
    }
}
