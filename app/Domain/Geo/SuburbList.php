<?php

namespace App\Domain\Geo;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Shared\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Every Australian suburb and locality with its postcode, state and map point (Sprint 29.9), so
 * suburb search and suggestions work everywhere. Loaded by default and refreshed from a public
 * list on request. Refreshing updates and adds; it never deletes a suburb, so listings,
 * territories and alerts that use one keep working.
 */
class SuburbList
{
    /** Below this many suburbs only the demo or a partial list is loaded. */
    public const FULL_LIST = 5000;

    /** Post office boxes and large mail receivers have postcodes but are not suburbs. */
    private const NOT_SUBURBS = ['post office boxes', 'lvr'];

    private const ALIASES = [
        'name' => ['suburb', 'locality', 'name', 'suburb_name'],
        'postcode' => ['postcode', 'post_code', 'pcode'],
        'state' => ['state', 'state_code'],
        'latitude' => ['latitude', 'lat'],
        'longitude' => ['longitude', 'long', 'lng', 'lon'],
        'type' => ['type'],
    ];

    public function __construct(private readonly Settings $settings) {}

    public function sourceUrl(): string
    {
        return (string) config('soldly.suburbs.source_url');
    }

    public function isShort(): bool
    {
        return Suburb::query()->count() < self::FULL_LIST;
    }

    /**
     * Downloads the list and loads it. The result is kept for the admin page.
     *
     * @return array{added: int, updated: int, skipped: int, total: int}
     */
    public function refresh(?string $url = null): array
    {
        $url ??= $this->sourceUrl();
        $path = tempnam(sys_get_temp_dir(), 'suburbs');
        if ($path === false) {
            throw new RuntimeException('Could not make a temporary file.');
        }
        try {
            $response = Http::timeout(120)->get($url);
            if (! $response->successful()) {
                throw new RuntimeException("The suburb list could not be downloaded (HTTP {$response->status()}).");
            }
            $body = $response->body(); // about 7 MB
            if (strlen($body) > 50 * 1024 * 1024) {
                throw new RuntimeException('The suburb list is larger than 50 MB, which is not expected.');
            }
            file_put_contents($path, $body);
            $result = $this->importCsv($path);
            $this->remember(true, $url, $result, null);

            return $result;
        } catch (Throwable $e) {
            $this->remember(false, $url, null, $e->getMessage());
            throw $e;
        } finally {
            @unlink($path);
        }
    }

    /**
     * Loads a CSV with suburb (or locality), postcode, state and, if present, lat, long and type.
     *
     * @return array{added: int, updated: int, skipped: int, total: int}
     */
    public function importCsv(string $path): array
    {
        $handle = is_readable($path) ? fopen($path, 'r') : false;
        if ($handle === false) {
            throw new RuntimeException("Cannot read {$path}.");
        }
        try {
            $header = fgetcsv($handle, escape: '\\');
            $columns = is_array($header) ? $this->mapColumns($header) : [];
            foreach (['name', 'postcode', 'state'] as $required) {
                if (! isset($columns[$required])) {
                    throw new RuntimeException("The suburb list needs a {$required} column.");
                }
            }

            $before = Suburb::query()->count();
            $skipped = 0;
            $seen = 0;
            $batch = [];
            while (($row = fgetcsv($handle, escape: '\\')) !== false) {
                $record = $this->record($row, $columns);
                if ($record === null) {
                    $skipped++;

                    continue;
                }
                $batch[$record['slug']] = $record; // the list repeats a few suburbs; keep one
                if (count($batch) >= 500) {
                    $seen += $this->write($batch);
                    $batch = [];
                }
            }
            $seen += $this->write($batch);
        } finally {
            fclose($handle);
        }

        $total = Suburb::query()->count();
        $added = $total - $before;

        return ['added' => $added, 'updated' => max(0, $seen - $added), 'skipped' => $skipped, 'total' => $total];
    }

    /**
     * What the admin page shows.
     *
     * @return array{total: int, by_state: array<string, int>, source: string, last: array<string, mixed>|null}
     */
    public function status(): array
    {
        $byState = Suburb::query()->groupBy('state')->selectRaw('state, count(*) as n')->pluck('n', 'state')->map(fn ($n) => (int) $n)->all();
        ksort($byState);
        $last = $this->settings->get('suburbs.last_refresh');

        return [
            'total' => array_sum($byState),
            'by_state' => $byState,
            'source' => $this->sourceUrl(),
            'last' => is_array($last) ? $last : null,
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $batch
     */
    private function write(array $batch): int
    {
        if ($batch === []) {
            return 0;
        }
        // Two spellings can share a web address ("St Kilda", "St. Kilda"): keep the one already here.
        $taken = Suburb::query()->whereIn('slug', array_keys($batch))->get(['name', 'postcode', 'state', 'slug']);
        foreach ($taken as $existing) {
            $row = $batch[$existing->slug] ?? null;
            if ($row !== null && [$row['name'], $row['postcode'], $row['state']] !== [$existing->name, $existing->postcode, $existing->state]) {
                unset($batch[$existing->slug]);
            }
        }
        if ($batch === []) {
            return 0;
        }
        $now = now();
        $rows = array_map(fn (array $r) => [...$r, 'created_at' => $now, 'updated_at' => $now], array_values($batch));
        DB::transaction(function () use ($rows): void {
            Suburb::query()->upsert($rows, ['name', 'postcode', 'state'], ['latitude', 'longitude', 'updated_at']);
            if (Location::hasLocationColumn('suburbs')) {
                DB::update('update suburbs set location = case when latitude is null or longitude is null then null else ST_SetSRID(ST_MakePoint(longitude::float8, latitude::float8), 4326)::geography end where slug in ('.implode(',', array_fill(0, count($rows), '?')).')',
                    array_column($rows, 'slug'));
            }
        });

        return count($rows);
    }

    /**
     * @param  array<int, string|null>  $header
     * @return array<string, int>
     */
    private function mapColumns(array $header): array
    {
        $normalised = array_map(fn (?string $h): string => strtolower(trim((string) $h, " \t\n\r\0\x0B\u{FEFF}")), $header);
        $columns = [];
        foreach (self::ALIASES as $field => $aliases) {
            foreach ($aliases as $alias) {
                $index = array_search($alias, $normalised, true);
                if ($index !== false) {
                    $columns[$field] = (int) $index;

                    break;
                }
            }
        }

        return $columns;
    }

    /**
     * @param  array<int, string|null>  $row
     * @param  array<string, int>  $columns
     * @return array{name: string, postcode: string, state: string, latitude: string|null, longitude: string|null, slug: string}|null
     */
    private function record(array $row, array $columns): ?array
    {
        $value = fn (string $field): string => isset($columns[$field]) ? trim((string) ($row[$columns[$field]] ?? '')) : '';

        if (in_array(strtolower($value('type')), self::NOT_SUBURBS, true)) {
            return null;
        }
        $name = mb_convert_case(mb_strtolower($value('name')), MB_CASE_TITLE);
        $postcode = str_pad($value('postcode'), 4, '0', STR_PAD_LEFT);
        $state = strtoupper($value('state'));
        if ($name === '' || mb_strlen($name) > 100 || ! preg_match('/^\d{4}$/', $postcode) || ! in_array($state, Suburb::STATES, true)) {
            return null;
        }
        $lat = $value('latitude');
        $lng = $value('longitude');
        $usable = is_numeric($lat) && is_numeric($lng) && (float) $lat !== 0.0 && (float) $lng !== 0.0;

        return [
            'name' => $name,
            'postcode' => $postcode,
            'state' => $state,
            'latitude' => $usable ? $lat : null,
            'longitude' => $usable ? $lng : null,
            'slug' => Str::slug("{$name}-{$state}-{$postcode}"),
        ];
    }

    /**
     * @param  array{added: int, updated: int, skipped: int, total: int}|null  $result
     */
    private function remember(bool $ok, string $url, ?array $result, ?string $error): void
    {
        $this->settings->set('suburbs.last_refresh', [
            'at' => now()->toIso8601String(),
            'ok' => $ok,
            'source' => $url,
            'result' => $result,
            'error' => $error !== null ? Str::limit($error, 300) : null,
        ]);
    }
}
