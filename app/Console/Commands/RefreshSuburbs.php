<?php

namespace App\Console\Commands;

use App\Domain\Geo\SuburbList;
use Illuminate\Console\Command;
use Throwable;

/**
 * Pulls every Australian suburb from the public list and loads it (Sprint 29.9). With --if-short
 * it only runs when the list is short (demo suburbs only), so the deploy script can run it every
 * time. A failure never stops a deploy: the site works with the suburbs it has.
 */
class RefreshSuburbs extends Command
{
    protected $signature = 'soldly:suburbs:refresh {--if-short : Only when fewer than the full list are loaded} {--url= : Another CSV address}';

    protected $description = 'Load every Australian suburb from the public list (adds and updates; never deletes)';

    public function handle(SuburbList $list): int
    {
        if ($this->option('if-short') && ! $list->isShort()) {
            $this->info('The full suburb list is already loaded.');

            return self::SUCCESS;
        }
        $url = $this->option('url');
        try {
            $result = $list->refresh(is_string($url) && $url !== '' ? $url : null);
        } catch (Throwable $e) {
            $this->warn('The suburb list was not refreshed: '.$e->getMessage());

            return $this->option('if-short') ? self::SUCCESS : self::FAILURE;
        }
        $this->info("Suburbs loaded: {$result['added']} new, {$result['updated']} updated, {$result['total']} in all.");

        return self::SUCCESS;
    }
}
