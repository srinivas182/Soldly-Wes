<?php

namespace App\Console\Commands;

use App\Domain\Demo\Demo;
use App\Domain\Identity\Staff\PlatformStaffSnapshot;
use App\Support\Brand;
use Illuminate\Console\Command;

/**
 * Clears the demo before the beta (Sprint 22.4): rebuilds the database with only what SoldSolo
 * ships with (plans, packages, portals, the home page) and keeps SoldSolo staff and their sign-in.
 * Refuses while demo mode is on, so it cannot be confused with the nightly demo reset.
 */
class LaunchFresh extends Command
{
    protected $signature = 'soldly:launch:fresh {--force : Skip the typed confirmation}';

    protected $description = 'Remove the demo data and start the beta with an empty SoldSolo';

    public function handle(PlatformStaffSnapshot $snapshot): int
    {
        if (Demo::enabled()) {
            $this->error('Demo mode is still on. Set SOLDLY_DEMO=false and SOLDLY_DEMO_DATA=false first.');

            return self::FAILURE;
        }
        $this->warn('This deletes every agency, listing, account and message, except '.Brand::name().' staff.');
        if (! $this->option('force') && (string) $this->ask('Type START to continue') !== 'START') {
            $this->line('Stopped. Nothing changed.');

            return self::FAILURE;
        }

        $staff = $snapshot->take();
        config(['soldly.demo_data' => false]);
        $this->call('migrate:fresh', ['--force' => true, '--seed' => true]);
        $kept = $snapshot->restore($staff);

        $this->info('Done. '.Brand::name()." is empty and ready for the beta. Kept {$kept} staff accounts.");
        $this->line('Next: php artisan soldly:launch:check');

        return self::SUCCESS;
    }
}
