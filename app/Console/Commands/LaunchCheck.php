<?php

namespace App\Console\Commands;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Security\VirusScanner;
use App\Domain\Sre\SreCosts;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\SoldlyRoute;
use App\Http\Controllers\HealthController;
use App\Models\User;
use App\Support\Brand;
use App\Support\LegacyHosts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Before the beta and before going live (Sprint 22.4): checks every setting a real launch needs and
 * says, in plain words, what is still missing. Exits with an error when something must be fixed.
 *
 *   php artisan soldly:launch:check          for the beta (Stripe test keys are fine)
 *   php artisan soldly:launch:check --live   for going live (real payments)
 */
class LaunchCheck extends Command
{
    protected $signature = 'soldly:launch:check {--live : Check for going live with real payments}';

    protected $description = 'Check the settings SoldSolo needs before the beta or going live';

    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $rows = [];

    private bool $blocking = false;

    public function handle(): int
    {
        $live = (bool) $this->option('live');
        // The command object is reused when called more than once in one process.
        $this->rows = [];
        $this->blocking = false;

        $this->row('Production mode, no debug pages', config('app.env') === 'production' && ! config('app.debug'), 'Set APP_ENV=production and APP_DEBUG=false.');
        $this->row('Address uses https', str_starts_with((string) config('app.url'), 'https://'), 'Set APP_URL to the https address.');
        $this->row('Demo mode off (no nightly reset, real emails)', ! config('soldly.demo.enabled'), 'Set SOLDLY_DEMO=false, then run php artisan soldly:launch:fresh to clear the demo data.');
        $this->row('Test two-step code removed', blank(config('soldly.demo.test_two_factor_code')), 'Remove SOLDLY_TEST_TWO_FACTOR_CODE.');
        $this->row('Company name on invoices', config('soldly.legal.entity_name') !== 'the operator of '.Brand::name(), 'Set SOLDLY_LEGAL_ENTITY.');
        $this->row('ABN on invoices', filled(config('soldly.legal.abn')), 'Set SOLDLY_ABN.');
        foreach (['enquiries_email' => 'SOLDLY_ENQUIRIES_EMAIL', 'support_email' => 'SOLDLY_SUPPORT_EMAIL', 'privacy_email' => 'SOLDLY_PRIVACY_EMAIL'] as $key => $env) {
            $this->row("Contact address {$env}", ! str_ends_with((string) config("soldly.contact.{$key}"), '.test'), "Set {$env} to a real, monitored address.");
        }
        $this->row('Emails really sent', ! in_array(config('mail.default'), ['log', 'array'], true), 'Set MAIL_MAILER and the mail service details.');
        $this->row('Legal pages reviewed by a lawyer', (bool) config('soldly.legal.reviewed'), 'Have the terms and privacy policy reviewed, then set SOLDLY_LEGAL_REVIEWED=true.', $live);

        $house = config('syndication.house_agency_id');
        $agency = filled($house) ? Agency::query()->find((int) $house) : null;
        $this->row('Partner agency for private listings', $agency !== null && $agency->licence_verified_at !== null,
            $agency === null ? 'Set SOLDLY_HOUSE_AGENCY_ID (Admin > Portal directory > Portals for '.Brand::name().'\'s storefront).' : "Check {$agency->name}'s licence in Admin > Agencies.");

        $secret = (string) config('services.stripe.secret');
        $stripe = match (true) {
            $secret === '' => false,
            $live => str_starts_with($secret, 'sk_live_') || str_starts_with($secret, 'rk_live_'),
            default => true,
        };
        $this->row($live ? 'Stripe live keys' : 'Stripe keys (test keys are fine for the beta)', $stripe && filled(config('services.stripe.webhook_secrets')),
            $live ? 'Set the live STRIPE_KEY, STRIPE_SECRET and STRIPE_WEBHOOK_SECRETS.' : 'Set STRIPE_KEY, STRIPE_SECRET and STRIPE_WEBHOOK_SECRETS (test mode).');
        $this->row('Bot protection on public forms', filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key')), 'Set TURNSTILE_SITE_KEY and TURNSTILE_SECRET_KEY (Cloudflare Turnstile).', $live);
        // Sprint 27.1: buyers need a texted code to make an offer or ask for a private inspection.
        $this->row('Text messages (offer and inspection codes)', filled(config('messaging.twilio.account_sid')) && filled(config('messaging.twilio.auth_token')) && filled(config('messaging.twilio.sms_from')),
            'Set TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN and TWILIO_SMS_FROM.');
        // Owner decision 13 December 2026: the Claude API directly; Bedrock only with Australian routing.
        $ai = match (config('ai.driver')) {
            'anthropic' => filled(config('ai.anthropic.key')),
            'bedrock' => str_starts_with((string) config('ai.bedrock.region', ''), 'ap-southeast-'),
            default => false,
        };
        $this->row('AI (writer, page drafts, buyer assistant, copilot)', $ai, 'Set AI_DRIVER=anthropic and ANTHROPIC_API_KEY. Without it the AI features are switched off.', false);
        $this->row('Error emails', (bool) config('soldly.alerts.enabled'), 'Set SOLDLY_ALERTS_EMAIL (and SOLDLY_ALERTS_ENABLED if not in production).', false);
        $this->row('Backups copied off the droplet', filled(config('soldly.backups.offsite_bucket')), 'Add the BACKUP_S3_* lines (DigitalOcean Spaces, SYD1).', $live);

        // Sprints 30 to 32: portals through Soldly, socialrealestate.ai, the statement and the move.
        if ($agency !== null) {
            foreach (SoldlyRoute::PORTALS as $key) {
                $portal = Portal::query()->where('key', $key)->first();
                $connected = $portal !== null && AgencyPortalAccount::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('portal_id', $portal->id)->where('status', 'connected')->exists();
                $this->row('Soldly\'s '.($portal->name ?? $key).' account connected', $connected, "Admin > Portal directory > Portals for {$agency->name}: enter Soldly's ".($portal->name ?? $key).' agency ID.', $live);
            }
        }
        $this->row('socialrealestate.ai connected', filled(config('sre.client_secret')) && filled(config('sre.events_secret')), 'Set SRE_CLIENT_SECRET and SRE_EVENTS_SECRET, then run php artisan soldly:sre:install.', false);
        $this->row('SRE statement email', filled(config('sre.statements_email')), 'Set SRE_STATEMENTS_EMAIL to socialrealestate.ai\'s accounts address.', false);
        $this->row('What Soldly pays SRE per package', app(SreCosts::class)->perPackageCents() > 0, 'Set it on Admin > Pricing (socialrealestate.ai card).', false);
        $brandDomain = Brand::domain();
        $this->row('Public address matches the brand domain', str_contains((string) config('app.url'), $brandDomain), "APP_URL should be on {$brandDomain}; see docs/deploy/move-to-soldly.md.", false);
        if ($brandDomain !== 'soldsolo.com.au') {
            $this->row('Old soldsolo.com.au addresses redirect', app(LegacyHosts::class)->isLegacy('soldsolo.com.au'), 'Set SOLDLY_LEGACY_HOSTS as in docs/deploy/move-to-soldly.md.');
        }
        $beat = Cache::get(HealthController::HEARTBEAT);
        $this->row('Scheduler running (last minute)', is_numeric($beat) && now()->getTimestamp() - (int) $beat < 180, 'Start the scheduler container (docs/deploy/docker.md).', $live);

        // Sprint 62.1: security hardening.
        $this->row('Sessions encrypted', (bool) config('session.encrypt'), 'Set SESSION_ENCRYPT=true.');
        $this->row('Cookies sent only over https', (bool) config('session.secure'), 'Set SESSION_SECURE_COOKIE=true.');
        $copies = self::secretCopies(base_path());
        $this->row('No copies of the .env file next to the app', $copies === [], 'Delete '.implode(', ', $copies).' (they hold passwords and keys).');
        $scanner = app(VirusScanner::class);
        $this->row('Uploads scanned for viruses', $scanner->enabled() && $scanner->scan(__FILE__)->isClean(),
            $scanner->enabled() ? 'Start the virus scanner: docker compose --profile antivirus up -d (it needs a few minutes to load).' : 'Set CLAMD_SOCKET=clamav:3310 and start the scanner: docker compose --profile antivirus up -d.', $live);
        $this->row('Cloudflare in front of the site (firewall, bot blocking)', (bool) config('soldly.security.cloudflare'), 'Put the domain behind Cloudflare, then set SOLDLY_BEHIND_CLOUDFLARE=true.', $live);

        $admins = User::query()->where('platform_role', 'super_admin')->get();
        $this->row('A super admin with two-step login', $admins->contains(fn (User $u) => $u->two_factor_confirmed_at !== null), 'Sign in as the super admin and turn on two-step login in Settings.');

        $this->table(['Check', 'Result', 'What to do'], $this->rows);
        if ($this->blocking) {
            $this->error('Not ready yet: fix the items marked "needs attention".');

            return self::FAILURE;
        }
        $this->info($live ? 'Ready to go live.' : 'Ready for the beta.');

        return self::SUCCESS;
    }

    /**
     * Backup or spare copies of the .env file in the app folder (.env.bak, .env.old, .env.2026-...).
     *
     * @return list<string>
     */
    public static function secretCopies(string $directory): array
    {
        $keep = ['.env', '.env.example', '.env.testing', '.env.dusk.local'];
        $found = [];
        foreach (glob(rtrim($directory, '/').'/.env*') ?: [] as $path) {
            $name = basename($path);
            if (is_file($path) && ! in_array($name, $keep, true)) {
                $found[] = $name;
            }
        }
        sort($found);

        return $found;
    }

    private function row(string $check, bool $ok, string $fix, bool $required = true): void
    {
        $this->rows[] = [$check, $ok ? 'ok' : ($required ? 'needs attention' : 'recommended'), $ok ? '' : $fix];
        $this->blocking = $this->blocking || (! $ok && $required);
    }
}
