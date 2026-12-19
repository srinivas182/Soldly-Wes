<?php

namespace App\Console\Commands;

use App\Domain\Demo\Demo;
use App\Domain\Identity\Staff\PlatformStaffSnapshot;
use App\Models\User;
use Database\Seeders\DemoWorldSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Rebuilds the demo site from scratch (Sprint 14.6): empties the database, runs the migrations,
 * and seeds the demo agency, people and the full demo world. Refuses to run unless demo mode is on,
 * and never runs once real people have accounts (Sprint 48.6): a live agency's data is never wiped
 * because demo mode was left on.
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
        $real = self::realAccounts();
        if ($real > 0) {
            $this->error("Not rebuilt: {$real} real account(s) are on this site (emails that are not demo .test addresses). "
                .'The rebuild deletes everything, so it never runs once real agencies or people are here. Turn demo mode off (SOLDLY_DEMO=false).');
            report(new \RuntimeException("Demo reset refused: {$real} real accounts on the site. Set SOLDLY_DEMO=false."));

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
            // The partner, designer and developer sign-ins and the test promo code come back every night too (tester report, 19 Dec 2026).
            $this->call('soldly:demo:accounts');
            Cache::flush();
            Cache::put('soldly.demo.reset_at', now()->toIso8601String(), now()->addDays(3));
        } finally {
            $this->call('up');
        }
        $this->info('Demo site rebuilt.');

        return self::SUCCESS;
    }

    /** People who are not platform staff and not on a demo ".test" address: real agents, sellers or buyers. */
    public static function realAccounts(): int
    {
        try {
            return User::query()->whereNull('platform_role')->where('email', 'not like', '%.test')->count();
        } catch (Throwable) {
            return 0; // a brand-new database without the users table yet
        }
    }
}
