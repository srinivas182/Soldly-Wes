<?php

namespace App\Console\Commands;

use App\Domain\Demo\Demo;
use App\Domain\Identity\Staff\PlatformStaffSnapshot;
use App\Models\User;
use Database\Seeders\DemoWorldSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
    protected $signature = 'soldly:demo:reset {--force : Skip the confirmation}
        {--list-real : Only list the real accounts (testers\' sign-ups) that stop the rebuild, and change nothing}
        {--include-real : Also remove those accounts and everything they made; head office stays (needs --confirm)}
        {--confirm= : The site address, typed to allow --include-real}
        {--empty : Start empty: head office only, no demo agencies (also when SOLDLY_DEMO_WORLD=false)}';

    protected $description = 'Wipe and rebuild the demo site data (demo mode only)';

    public function handle(PlatformStaffSnapshot $snapshot): int
    {
        if (! Demo::enabled()) {
            $this->error('Demo mode is off (SOLDLY_DEMO=false). This command only runs on the demo site, because it deletes everything.');

            return self::FAILURE;
        }
        $real = self::realAccounts();
        // Sprint 51.10 (owner, 21 Dec 2026: "keep only HQ, reset all other"): see who the real accounts are, and
        // on purpose, with the site's address typed, start fresh without them. Head office keeps its sign-ins.
        if ($this->option('list-real')) {
            $this->listReal();

            return self::SUCCESS;
        }
        if ($real > 0 && $this->option('include-real')) {
            $domain = (string) config('soldly.domains.platform');
            if ((string) $this->option('confirm') !== $domain) {
                $this->listReal();
                $this->error("Not rebuilt. To remove these {$real} account(s) and everything they made, run again with --confirm={$domain}.");

                return self::FAILURE;
            }
            $this->warn("Removing {$real} real account(s) and everything they made. Head office's sign-ins stay.");
            $real = 0;
        }
        if ($real > 0) {
            $this->error("Not rebuilt: {$real} real account(s) are on this site (emails that are not demo .test addresses). "
                .'The rebuild deletes everything, so it never runs once real agencies or people are here. Turn demo mode off (SOLDLY_DEMO=false).');
            report(new \RuntimeException("Demo reset refused: {$real} real accounts on the site. Set SOLDLY_DEMO=false."));

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm('This deletes all data on this demo site and rebuilds it. Continue?')) {
            return self::FAILURE;
        }
        // Sprint 52.5: an empty start keeps only head office; no Northbank, Geelong or demo sign-ins.
        $empty = (bool) $this->option('empty') || ! config('soldly.demo.world');
        config(['soldly.demo_data' => ! $empty]);
        $this->call('down', ['--retry' => 60]);
        try {
            if (config('listing.store') !== 'spaces') {
                Storage::disk('local')->deleteDirectory('media/listings'); // yesterday's demo photos
            }
            // SoldSolo staff keep their password and two-step login through the rebuild (Sprint 19.1).
            $staff = $snapshot->take();
            $this->call('migrate:fresh', ['--force' => true, '--seed' => true]);
            if (! $empty) {
                $this->call('db:seed', ['--class' => DemoWorldSeeder::class, '--force' => true]);
            }
            $snapshot->restore($staff);
            if ($empty) {
                $this->startEmpty();
            } else {
                // The partner, designer and developer sign-ins and the test promo code come back every night too (tester report, 19 Dec 2026).
                $this->call('soldly:demo:accounts');
            }
            Cache::flush();
            Cache::put('soldly.demo.reset_at', now()->toIso8601String(), now()->addDays(3));
        } finally {
            $this->call('up');
        }
        $this->info($empty ? 'Fresh start: only head office is left. No demo agencies were built.' : 'Demo site rebuilt.');

        return self::SUCCESS;
    }

    /** What a new site gets on its first deploy, for an empty start (Sprint 52.5). A failure never stops the reset. */
    private function startEmpty(): void
    {
        foreach (['soldly:suburbs:refresh' => ['--if-short' => true], 'soldly:site:starter' => [], 'soldly:academy:starter' => []] as $command => $args) {
            try {
                $this->call($command, $args);
            } catch (Throwable $e) {
                $this->warn("{$command} skipped: {$e->getMessage()}");
            }
        }
    }

    /** The real accounts, with the agencies they belong to, for checking before a fresh start. */
    private function listReal(): void
    {
        $rows = User::query()->whereNull('platform_role')->where('email', 'not like', '%.test')->orderBy('created_at')->get()
            ->map(fn (User $u) => [$u->email, $u->name, $u->created_at?->timezone('Australia/Sydney')->format('j M Y'),
                DB::table('agency_user')->join('agencies', 'agencies.id', '=', 'agency_user.agency_id')->where('agency_user.user_id', $u->id)->pluck('agencies.name')->implode(', ')]);
        $this->table(['Email', 'Name', 'Signed up', 'Agencies'], $rows->all());
        $this->line($rows->count().' real account(s). Head office sign-ins are not listed and are kept.');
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
