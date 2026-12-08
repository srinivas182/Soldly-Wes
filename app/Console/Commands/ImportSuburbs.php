<?php

namespace App\Console\Commands;

use App\Domain\Geo\Models\Suburb;
use Illuminate\Console\Command;

/**
 * Loads Australian suburbs and postcodes from a CSV file.
 *
 * Expected columns (header row, any order, case-insensitive):
 *   suburb (or locality / name), postcode, state, latitude (or lat), longitude (or long / lng)
 * Re-running updates existing rows, so the list can be refreshed safely.
 */
class ImportSuburbs extends Command
{
    protected $signature = 'soldly:suburbs:import {file : Path to the CSV file}';

    protected $description = 'Import Australian suburbs and postcodes from a CSV file';

    private const ALIASES = [
        'name' => ['suburb', 'locality', 'name', 'suburb_name'],
        'postcode' => ['postcode', 'post_code', 'pcode'],
        'state' => ['state', 'state_code'],
        'latitude' => ['latitude', 'lat'],
        'longitude' => ['longitude', 'long', 'lng', 'lon'],
    ];

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        $handle = is_readable($path) ? fopen($path, 'r') : false;

        if ($handle === false) {
            $this->error("Cannot read {$path}.");

            return self::FAILURE;
        }

        $header = fgetcsv($handle, escape: '\\');
        $columns = is_array($header) ? $this->mapColumns($header) : [];

        foreach (['name', 'postcode', 'state'] as $required) {
            if (! isset($columns[$required])) {
                $this->error("The CSV needs a {$required} column.");
                fclose($handle);

                return self::FAILURE;
            }
        }

        $imported = 0;
        $skipped = 0;

        while (($row = fgetcsv($handle, escape: '\\')) !== false) {
            $record = $this->record($row, $columns);

            if ($record === null) {
                $skipped++;

                continue;
            }

            Suburb::query()->updateOrCreate(
                ['name' => $record['name'], 'postcode' => $record['postcode'], 'state' => $record['state']],
                ['latitude' => $record['latitude'], 'longitude' => $record['longitude']],
            );
            $imported++;
        }

        fclose($handle);

        $this->info("Imported {$imported} suburbs. Skipped {$skipped} rows that were incomplete or invalid.");

        return self::SUCCESS;
    }

    /**
     * @param  array<int, string|null>  $header
     * @return array<string, int>
     */
    private function mapColumns(array $header): array
    {
        $normalised = array_map(fn (?string $h): string => strtolower(trim((string) $h)), $header);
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
     * @return array{name: string, postcode: string, state: string, latitude: string|null, longitude: string|null}|null
     */
    private function record(array $row, array $columns): ?array
    {
        $value = fn (string $field): string => isset($columns[$field]) ? trim((string) ($row[$columns[$field]] ?? '')) : '';

        $name = mb_convert_case(strtolower($value('name')), MB_CASE_TITLE);
        $postcode = str_pad($value('postcode'), 4, '0', STR_PAD_LEFT);
        $state = strtoupper($value('state'));

        if ($name === '' || ! preg_match('/^\d{4}$/', $postcode) || ! in_array($state, Suburb::STATES, true)) {
            return null;
        }

        $lat = $value('latitude');
        $lng = $value('longitude');

        return [
            'name' => $name,
            'postcode' => $postcode,
            'state' => $state,
            'latitude' => is_numeric($lat) ? $lat : null,
            'longitude' => is_numeric($lng) ? $lng : null,
        ];
    }
}
