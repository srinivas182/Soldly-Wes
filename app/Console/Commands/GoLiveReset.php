<?php

namespace App\Console\Commands;

use App\Domain\Demo\Demo;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Go-live reset (owner, 18 Dec 2026): the test droplet becomes the live site. Wipes everything made
 * while testing (accounts, agencies, listings, orders, messages and their files) and keeps what head
 * office set up: platform settings, integrations, plans and pricing, Soldly's own storefront and its
 * packages, head office's Academy courses, suburbs, portals, the partner directories, templates and the
 * super admins (with their passwords and two-step login).
 *
 * Run once, through deploy/docker/go-live-reset.sh, which backs up the database and files first. It
 * shows what it will do, asks for the site's address to be typed, and refuses to run a second time.
 */
class GoLiveReset extends Command
{
    /** Kept as they are. */
    public const KEEP = [
        'migrations', 'agency_plans', 'platform_settings', 'integration_settings', 'features', 'suburbs', 'suburb_medians',
        'exchange_rates', 'currency_rates', 'portals', 'directory_conveyancers', 'letterbox_partners', 'reel_music_tracks',
        'site_templates', 'releases', 'mcs_angles', 'mcs_cards', 'import_templates', 'cells',
    ];

    /** Only head office's rows are kept: table => which rows stay. */
    public const KEEP_WHERE = [
        'users' => "platform_role IS NOT NULL AND email NOT LIKE '%.test'",
        'storefronts' => 'is_house = true',
        'seller_packages' => 'storefront_id IS NULL OR storefront_id IN (SELECT id FROM storefronts WHERE is_house = true)',
        'storefront_domains' => 'storefront_id IN (SELECT id FROM storefronts WHERE is_house = true)',
        'storefront_payment_accounts' => 'storefront_id IN (SELECT id FROM storefronts WHERE is_house = true)',
        'academy_courses' => 'agency_id IS NULL',
        'academy_lessons' => 'course_id IN (SELECT id FROM academy_courses WHERE agency_id IS NULL)',
        'academy_quiz_questions' => 'lesson_id IN (SELECT l.id FROM academy_lessons l JOIN academy_courses c ON c.id = l.course_id WHERE c.agency_id IS NULL)',
        'academy_course_scenarios' => 'course_id IN (SELECT id FROM academy_courses WHERE agency_id IS NULL)',
        'marketing_templates' => 'agency_id IS NULL',
        'proposal_templates' => 'agency_id IS NULL',
        'pay_later_partners' => 'agency_id IS NULL',
        'api_clients' => 'agency_id IS NULL',
        'webhook_endpoints' => 'api_client_id IN (SELECT id FROM api_clients WHERE agency_id IS NULL)',
        'site_pages' => "site = 'platform' OR site IN (SELECT 'storefront:' || id FROM storefronts WHERE is_house = true)",
        'site_settings' => "site = 'platform' OR site IN (SELECT 'storefront:' || id FROM storefronts WHERE is_house = true)",
        'site_page_versions' => "site_page_id IN (SELECT id FROM site_pages WHERE site = 'platform' OR site IN (SELECT 'storefront:' || id FROM storefronts WHERE is_house = true))",
    ];

    /** File folders of what is wiped (both the private and the public disk). Head office's files (academy, videos, reel music, site, storefronts) stay. */
    public const FILE_FOLDERS = [
        'media', 'listings', 'soldly-listings', 'imports', 'vault', 'esign', 'signed', 'agents', 'offices', 'agent-sites', 'areas',
        'help-tasks', 'ideas', 'projects', 'authorities', 'rental-applicants', 'disclosure-records', 'finance', 'voice-notes', 'reels',
        'letterbox', 'feeds', 'ads', 'website-requests', 'brand', 'connection-tests',
    ];

    public const DONE = 'go_live.reset_at';

    protected $signature = 'soldly:go-live:reset {--backup= : The backup taken just before (go-live-reset.sh fills this in)} {--confirm= : The site address, instead of typing it} {--connection=owner : The database connection; the owner, who can switch off foreign key checks}';

    protected $description = 'Wipe all test data and keep head office\'s set-up, once, before going live';

    public function handle(Settings $settings, AuditLogger $audit): int
    {
        $domain = (string) config('soldly.domains.platform');
        // As the database owner (config/database.php "owner"): the app's own user, once it has one, cannot.
        DB::setDefaultConnection((string) $this->option('connection'));
        if ($settings->get(self::DONE) !== null) {
            $this->error('The go-live reset has already been run ('.$settings->get(self::DONE).'). It only runs once.');

            return self::FAILURE;
        }
        if (Demo::enabled()) {
            $this->error('Demo mode is on. Turn it off first (SOLDLY_DEMO=false in .env): otherwise the nightly demo reset would refill the site with demo data.');

            return self::FAILURE;
        }
        if (trim((string) $this->option('backup')) === '') {
            $this->error('Take a backup first: run deploy/docker/go-live-reset.sh, which backs up the database and files and then runs this.');

            return self::FAILURE;
        }
        if (! $this->canSkipForeignKeys()) {
            $this->error('The database user cannot switch off foreign key checks for the reset (it needs to be the database owner, as on the Docker database).');

            return self::FAILURE;
        }

        $plan = $this->plan();
        $this->table(['Table', 'Rows now', 'Rows kept'], array_map(fn (array $r) => [$r['table'], $r['now'], $r['kept']], array_filter($plan, fn (array $r) => $r['now'] > 0)));
        $wiped = array_sum(array_map(fn (array $r) => $r['now'] - $r['kept'], $plan));
        $staff = (int) DB::table('users')->whereRaw(self::KEEP_WHERE['users'])->count();
        $this->warn("This deletes {$wiped} rows of test data and their files. It keeps {$staff} head office sign-in(s) and head office's set-up.");
        if ($staff === 0) {
            $this->error('No head office sign-in would be kept (a super admin with a real email). Add one first, or nobody could sign in.');

            return self::FAILURE;
        }

        $typed = (string) ($this->option('confirm') ?? $this->ask("Type the site's address ({$domain}) to go ahead"));
        if ($typed !== $domain) {
            $this->error('Not confirmed. Nothing was changed.');

            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($plan): void {
                DB::statement('SET LOCAL session_replication_role = replica'); // foreign keys are put right below
                foreach ($plan as $row) {
                    if ($row['keep'] === 'all') {
                        continue;
                    }
                    $where = $row['keep'] === 'none' ? '' : ' WHERE NOT ('.self::KEEP_WHERE[$row['table']].')';
                    DB::statement('DELETE FROM '.$this->quote($row['table']).$where);
                }
                DB::statement('SET LOCAL session_replication_role = DEFAULT');
                $this->clearDanglingLinks(array_column(array_filter($plan, fn (array $r) => $r['keep'] !== 'none'), 'table'));
                foreach ($plan as $row) {
                    if ($row['keep'] === 'none') {
                        $this->restartIds($row['table']);
                    }
                }
            });
        } catch (Throwable $e) {
            $this->error('Stopped, and nothing was changed: '.$e->getMessage());

            return self::FAILURE;
        }

        $files = $this->deleteFiles();
        Cache::flush();
        // Jobs queued for test data would only fail; the cell directory is rebuilt for what is left.
        foreach (['redis', 'redis-long'] as $connection) {
            try {
                Artisan::call('queue:clear', ['connection' => $connection, '--queue' => $connection === 'redis' ? 'default' : 'long', '--force' => true]);
            } catch (Throwable) {
                // No Redis queue here.
            }
        }
        Artisan::call('soldly:cells:directory-sync');
        $settings->set(self::DONE, now()->toIso8601String());
        $audit->log('platform.go_live_reset', null, [], ['backup' => (string) $this->option('backup'), 'rows_wiped' => $wiped, 'kept_staff' => $staff]);
        $this->info("Done. {$wiped} rows and {$files} file folder(s) of test data removed. The site is ready to go live.");
        $this->line('Next: sign in as a super admin, check Admin → Plans & pricing and Integrations, then switch on Stripe live keys.');

        return self::SUCCESS;
    }

    /**
     * Every table with what it holds now and what is kept.
     *
     * @return list<array{table: string, now: int, kept: int, keep: string}>
     */
    public function plan(): array
    {
        $tables = array_map(fn ($r) => (string) $r->table_name, DB::select("SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema() AND table_type = 'BASE TABLE' ORDER BY table_name"));
        $plan = [];
        foreach ($tables as $table) {
            $now = (int) DB::table($table)->count();
            $keep = in_array($table, self::KEEP, true) ? 'all' : (array_key_exists($table, self::KEEP_WHERE) ? 'some' : 'none');
            $kept = match ($keep) {
                'all' => $now,
                'some' => (int) DB::table($table)->whereRaw(self::KEEP_WHERE[$table])->count(),
                default => 0,
            };
            $plan[] = ['table' => $table, 'now' => $now, 'kept' => $kept, 'keep' => $keep];
        }

        return $plan;
    }

    /**
     * A kept row that pointed at something wiped (a template "created by" a test account) is unlinked.
     * If such a link cannot be empty, the reset stops before anything is changed.
     *
     * @param  list<string>  $kept
     */
    private function clearDanglingLinks(array $kept): void
    {
        $links = DB::select(<<<'SQL'
            SELECT tc.table_name AS child, kcu.column_name AS col, ccu.table_name AS parent, ccu.column_name AS parent_col, c.is_nullable
            FROM information_schema.table_constraints tc
            JOIN information_schema.key_column_usage kcu ON kcu.constraint_name = tc.constraint_name AND kcu.table_schema = tc.table_schema
            JOIN information_schema.constraint_column_usage ccu ON ccu.constraint_name = tc.constraint_name AND ccu.table_schema = tc.table_schema
            JOIN information_schema.columns c ON c.table_name = tc.table_name AND c.column_name = kcu.column_name AND c.table_schema = tc.table_schema
            WHERE tc.constraint_type = 'FOREIGN KEY' AND tc.table_schema = current_schema()
            SQL);
        foreach ($links as $l) {
            if (! in_array($l->child, $kept, true)) {
                continue;
            }
            $dangling = sprintf('%1$s IS NOT NULL AND NOT EXISTS (SELECT 1 FROM %2$s p WHERE p.%3$s = %4$s.%1$s)',
                $this->quote($l->col), $this->quote($l->parent), $this->quote($l->parent_col), $this->quote($l->child));
            if ((int) DB::table($l->child)->whereRaw($dangling)->count() === 0) {
                continue;
            }
            if ($l->is_nullable !== 'YES') {
                throw new RuntimeException("{$l->child}.{$l->col} would point at a removed {$l->parent} row and cannot be empty. Add {$l->child} to the rules in GoLiveReset.");
            }
            DB::statement('UPDATE '.$this->quote($l->child).' SET '.$this->quote($l->col).' = NULL WHERE '.$dangling);
        }
    }

    private function restartIds(string $table): void
    {
        $hasId = DB::selectOne("SELECT 1 AS x FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = 'id'", [$table]) !== null;
        if (! $hasId) {
            return;
        }
        $sequence = DB::selectOne('SELECT pg_get_serial_sequence(?, ?) AS s', [$table, 'id'])?->s ?? null;
        if (is_string($sequence) && $sequence !== '') {
            DB::statement("ALTER SEQUENCE {$sequence} RESTART WITH 1");
        }
    }

    private function deleteFiles(): int
    {
        $n = 0;
        foreach (array_unique(['local', 'public', (string) config('listing.disk', 'local')]) as $disk) {
            try {
                $store = Storage::disk($disk);
                foreach (self::FILE_FOLDERS as $folder) {
                    if ($store->directoryExists($folder)) {
                        $store->deleteDirectory($folder);
                        $n++;
                    }
                }
            } catch (Throwable) {
                // A disk that is not set up has nothing to delete.
            }
        }

        return $n;
    }

    private function canSkipForeignKeys(): bool
    {
        try {
            return (bool) DB::selectOne('SELECT rolsuper FROM pg_roles WHERE rolname = current_user')?->rolsuper;
        } catch (Throwable) {
            return false;
        }
    }

    private function quote(string $name): string
    {
        return '"'.str_replace('"', '""', $name).'"';
    }
}
