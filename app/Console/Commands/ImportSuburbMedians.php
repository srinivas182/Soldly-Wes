<?php

namespace App\Console\Commands;

use App\Domain\Geo\Address\SuburbMatcher;
use App\Domain\Valuation\Models\SuburbMedian;
use App\Domain\Valuation\PropertyType;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

/**
 * Loads suburb median sale prices from published open data (for example a state valuer-general
 * or property sales report), prepared as a CSV with a header row:
 *
 *   suburb, state, postcode, property_type (house or unit), median_price, sales_count, period_end
 *
 * The source name is stored with every row and shown next to every figure.
 */
class ImportSuburbMedians extends Command
{
    protected $signature = 'soldly:medians:import {file : CSV file} {--source= : Name of the publisher and report} {--source-url= : Link to the source}';

    protected $description = 'Import suburb median sale prices from open data';

    public function handle(SuburbMatcher $matcher): int
    {
        $source = trim((string) $this->option('source'));
        if ($source === '') {
            $this->error('Give the data source with --source, for example --source="Victorian Property Sales Report, Q3 2026".');

            return self::FAILURE;
        }

        $path = (string) $this->argument('file');
        $handle = is_readable($path) ? fopen($path, 'r') : false;
        if ($handle === false) {
            $this->error("Cannot read {$path}.");

            return self::FAILURE;
        }

        $header = array_map(fn ($c) => Str::snake(trim((string) $c)), fgetcsv($handle, escape: '\\') ?: []);
        $imported = 0;
        $skipped = 0;

        while (($row = fgetcsv($handle, escape: '\\')) !== false) {
            if (count($row) !== count($header)) {
                $skipped++;

                continue;
            }
            $r = array_combine($header, array_map(fn ($v) => trim((string) $v), $row));

            $type = PropertyType::tryFrom(Str::lower($r['property_type'] ?? ''));
            $price = (int) preg_replace('/[^0-9]/', '', $r['median_price'] ?? '');
            $suburbId = $matcher->match($r['suburb'] ?? '', $r['state'] ?? '', $r['postcode'] ?? '');

            try {
                $period = CarbonImmutable::parse($r['period_end'] ?? '');
            } catch (Throwable) {
                $period = null;
            }

            if ($type === null || ! in_array($type, [PropertyType::House, PropertyType::Unit], true) || $price <= 0 || $suburbId === null || $period === null) {
                $skipped++;

                continue;
            }

            $median = SuburbMedian::query()
                ->where('suburb_id', $suburbId)
                ->where('property_type', $type->value)
                ->whereDate('period_end', $period->toDateString())
                ->first() ?? new SuburbMedian(['suburb_id' => $suburbId, 'property_type' => $type->value, 'period_end' => $period->toDateString()]);

            $median->fill([
                'median_price' => $price,
                'sales_count' => is_numeric($r['sales_count'] ?? null) ? (int) $r['sales_count'] : null,
                'source' => $source,
                'source_url' => $this->option('source-url') ?: null,
            ])->save();
            $imported++;
        }
        fclose($handle);

        $this->info("Imported {$imported} medians, skipped {$skipped} rows (unknown suburb, type or price).");

        return self::SUCCESS;
    }
}
