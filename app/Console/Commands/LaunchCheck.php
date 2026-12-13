<?php

namespace App\Console\Commands;

use App\Domain\Agency\Models\Agency;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Console\Command;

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
        $this->row('AI (writer, buyer assistant, copilot)', config('ai.driver') === 'bedrock', 'Optional: set AI_DRIVER=bedrock and the BEDROCK_* lines. Without it the AI writer, buyer assistant and copilot are switched off.', false);
        $this->row('Error emails', (bool) config('soldly.alerts.enabled'), 'Set SOLDLY_ALERTS_EMAIL (and SOLDLY_ALERTS_ENABLED if not in production).', false);
        $this->row('Backups copied off the droplet', filled(config('soldly.backups.offsite_bucket')), 'Add the BACKUP_S3_* lines (DigitalOcean Spaces, SYD1).', $live);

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

    private function row(string $check, bool $ok, string $fix, bool $required = true): void
    {
        $this->rows[] = [$check, $ok ? 'ok' : ($required ? 'needs attention' : 'recommended'), $ok ? '' : $fix];
        $this->blocking = $this->blocking || (! $ok && $required);
    }
}
