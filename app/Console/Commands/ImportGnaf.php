<?php

namespace App\Console\Commands;

use App\Domain\Shared\Search\Meilisearch;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Loads G-NAF Core (Geoscape's flattened national address file, open data under CC BY 4.0)
 * into the Meilisearch address index used for street address suggestions.
 *
 * Expects the pipe-separated G-NAF Core file with its header row. Alias addresses are skipped.
 * Safe to re-run: documents are keyed by ADDRESS_DETAIL_PID and replaced.
 */
class ImportGnaf extends Command
{
    protected $signature = 'soldly:gnaf:import {file : Path to the G-NAF Core .psv file} {--batch=5000 : Documents per request} {--limit=0 : Stop after this many rows (testing)}';

    protected $description = 'Import G-NAF Core addresses into the address search index';

    public function handle(Meilisearch $meili): int
    {
        if (! $meili->configured()) {
            $this->error('Set MEILISEARCH_HOST (and MEILISEARCH_KEY) first.');

            return self::FAILURE;
        }

        $path = (string) $this->argument('file');
        $handle = is_readable($path) ? fopen($path, 'r') : false;
        if ($handle === false) {
            $this->error("Cannot read {$path}.");

            return self::FAILURE;
        }

        $header = fgetcsv($handle, separator: '|', escape: '\\');
        $columns = array_flip(array_map(fn ($c) => Str::upper(trim((string) $c)), $header ?: []));
        foreach (['ADDRESS_DETAIL_PID', 'ADDRESS_LABEL', 'LOCALITY_NAME', 'STATE', 'POSTCODE'] as $required) {
            if (! isset($columns[$required])) {
                $this->error("Missing column {$required}. Is this the G-NAF Core file?");
                fclose($handle);

                return self::FAILURE;
            }
        }

        $index = (string) config('valuation.address.gnaf_index');
        $meili->updateSettings($index, [
            'searchableAttributes' => ['street_address', 'locality', 'postcode', 'state'],
            'displayedAttributes' => ['id', 'street_address', 'locality', 'state', 'postcode', 'latitude', 'longitude'],
        ]);

        $batchSize = max(1, (int) $this->option('batch'));
        $limit = (int) $this->option('limit');
        $batch = [];
        $rows = 0;
        $imported = 0;

        while (($row = fgetcsv($handle, separator: '|', escape: '\\')) !== false) {
            $rows++;
            if ($limit > 0 && $rows > $limit) {
                break;
            }

            $doc = $this->document($row, $columns);
            if ($doc === null) {
                continue;
            }

            $batch[] = $doc;
            if (count($batch) >= $batchSize) {
                $meili->addDocuments($index, $batch);
                $imported += count($batch);
                $batch = [];
                $this->output->write("\r{$imported} addresses");
            }
        }
        fclose($handle);

        if ($batch !== []) {
            $meili->addDocuments($index, $batch);
            $imported += count($batch);
        }

        $this->newLine();
        $this->info("Sent {$imported} addresses to the \"{$index}\" index. Meilisearch indexes them in the background.");

        return self::SUCCESS;
    }

    /**
     * @param  array<int, string|null>  $row
     * @param  array<string, int>  $columns
     * @return array<string, mixed>|null
     */
    private function document(array $row, array $columns): ?array
    {
        $get = fn (string $name): string => trim((string) ($row[$columns[$name] ?? -1] ?? ''));

        if (isset($columns['ALIAS_PRINCIPAL']) && $get('ALIAS_PRINCIPAL') === 'A') {
            return null;
        }

        $label = $get('ADDRESS_LABEL');
        $locality = $get('LOCALITY_NAME');
        $state = Str::upper($get('STATE'));
        $postcode = $get('POSTCODE');
        $id = $get('ADDRESS_DETAIL_PID');

        if ($id === '' || $label === '' || $locality === '' || $postcode === '') {
            return null;
        }

        // ADDRESS_LABEL is "10 SMITH STREET, SEAVIEW VIC 3999": the street part is before the
        // last comma.
        $street = str_contains($label, ',') ? Str::beforeLast($label, ',') : $label;

        return [
            'id' => $id,
            'street_address' => Str::title(Str::lower(trim($street))),
            'locality' => Str::title(Str::lower($locality)),
            'state' => $state,
            'postcode' => $postcode,
            'latitude' => is_numeric($get('LATITUDE')) ? (float) $get('LATITUDE') : null,
            'longitude' => is_numeric($get('LONGITUDE')) ? (float) $get('LONGITUDE') : null,
        ];
    }
}
