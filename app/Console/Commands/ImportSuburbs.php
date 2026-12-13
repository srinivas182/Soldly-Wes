<?php

namespace App\Console\Commands;

use App\Domain\Geo\SuburbList;
use Illuminate\Console\Command;
use Throwable;

/**
 * Loads Australian suburbs and postcodes from a CSV file.
 *
 * Expected columns (header row, any order, case-insensitive):
 *   suburb (or locality / name), postcode, state, latitude (or lat), longitude (or long / lng)
 * Re-running updates existing rows, so the list can be refreshed safely. To pull the national
 * list from the internet instead, use soldly:suburbs:refresh (Sprint 29.9).
 */
class ImportSuburbs extends Command
{
    protected $signature = 'soldly:suburbs:import {file : Path to the CSV file}';

    protected $description = 'Import Australian suburbs and postcodes from a CSV file';

    public function handle(SuburbList $list): int
    {
        try {
            $result = $list->importCsv((string) $this->argument('file'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Imported {$result['added']} new and updated {$result['updated']} suburbs. Skipped {$result['skipped']} rows that were incomplete, invalid or not suburbs. {$result['total']} suburbs in all.");

        return self::SUCCESS;
    }
}
