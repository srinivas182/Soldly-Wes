<?php

namespace App\Console\Commands;

use App\Domain\Demo\Demo;
use App\Domain\Identity\Staff\PlatformStaffSnapshot;
use Database\Seeders\DemoWorldSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Rebuilds the demo site from scratch (Sprint 14.6): empties the database, runs the migrations,
 * and seeds the demo agency, people and the full demo world. Refuses to run unless demo mode is on.
 */
class ResetDemo extends Command
{
    protected $signature = 'soldly:demo:reset {--force : Skip the confirmation}';

    protected $description = 'Wipe and rebuild the demo site data (demo mode only)';

    public function handle(PlatformStaffSnapshot $snapshot): int
    {
        if (! Demo::enabled()) {
            $this->error('Demo mode is off (SOLDLY_DEMO=false). This command only runs on the demo site, because it deletes everything.');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm('This deletes all data on this demo site and rebuilds it. Continue?')) {
            return self::FAILURE;
        }
        config(['soldly.demo_data' => true]);
        $this->call('down', ['--retry' => 60]);
        try {
            if (config('listing.store') !== 'spaces') {
                Storage::disk('local')->deleteDirectory('media/listings'); // yesterday's demo photos
            }
            // SoldSolo staff keep their password and two-step login through the rebuild (Sprint 19.1).
            $staff = $snapshot->take();
            $this->call('migrate:fresh', ['--force' => true, '--seed' => true]);
            $this->call('db:seed', ['--class' => DemoWorldSeeder::class, '--force' => true]);
            $snapshot->restore($staff);
            Cache::flush();
            Cache::put('soldly.demo.reset_at', now()->toIso8601String(), now()->addDays(3));
        } finally {
            $this->call('up');
        }
        $this->info('Demo site rebuilt.');

        return self::SUCCESS;
    }
}
