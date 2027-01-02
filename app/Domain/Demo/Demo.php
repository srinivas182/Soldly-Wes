<?php

namespace App\Domain\Demo;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Demo mode for the prospect test site (Sprint 14.6). Everything that would leave SoldSolo is
 * captured in "Messages sent" instead.
 */
class Demo
{
    /** Hosts any request may reach in the demo: AI in Sydney, plus whatever the server adds. */
    private const ALWAYS = ['bedrock-runtime.ap-southeast-2.amazonaws.com', 'api.anthropic.com', 'api.openai.com', 'localhost', '127.0.0.1']; // the AI providers (Sprint 28.1); OpenAI speech to text (50.12)

    /** Public, read-only lookups and demo photos: GET only. */
    private const READ_ONLY = ['abr.business.gov.au', 'www.rba.gov.au', 'images.unsplash.com', 'api.addressfinder.io', 'api.brevo.com', 'www.matthewproctor.com']; // Brevo: the key check only (Sprint 28.1); the suburb list (Sprint 29.9)

    public static function enabled(): bool
    {
        return (bool) config('soldly.demo.enabled');
    }

    /**
     * The mailer that sends real emails on the test site, or null when emails are only kept (Sprint 54.3):
     * "On the test site: Send emails for real" is on and a real mailer is chosen in Admin > Integrations.
     */
    public static function realMailer(): ?string
    {
        $mailer = config('soldly.demo.mailer');

        return config('soldly.demo.real_email') && is_string($mailer) && ! in_array($mailer, ['', 'demo', 'log'], true)
            && is_array(config("mail.mailers.{$mailer}")) ? $mailer : null;
    }

    /** Stops demo mode starting on a production server unless that was meant. */
    public static function assertAllowed(): void
    {
        if (self::enabled() && app()->environment('production') && ! config('soldly.demo.allowed_in_production')) {
            throw new RuntimeException('SOLDLY_DEMO is on with APP_ENV=production. Set SOLDLY_DEMO_ALLOWED_IN_PRODUCTION=true if this really is the demo server.');
        }
    }

    /** Whether a web request may leave the demo. */
    public static function mayReach(string $method, string $host): bool
    {
        $host = strtolower($host);
        $own = array_filter([
            parse_url((string) config('app.url'), PHP_URL_HOST),
            parse_url((string) config('valuation.meilisearch.host'), PHP_URL_HOST),
            parse_url((string) config('listing.spaces.endpoint'), PHP_URL_HOST),
        ]);
        foreach ([...self::ALWAYS, ...$own, ...(array) config('soldly.demo.allow_hosts')] as $allowed) {
            $allowed = strtolower((string) $allowed);
            if ($allowed !== '' && ($host === $allowed || str_ends_with($host, '.'.$allowed))) {
                return true;
            }
        }
        if ($host === 'api.brevo.com' && config('soldly.demo.real_email')) {
            return true; // Sprint 53.1: real emails while testing
        }
        if (strtoupper($method) === 'GET' && in_array($host, ['api.twilio.com', 'numbers.twilio.com'], true) && ! str_starts_with((string) config('messaging.twilio.account_sid'), 'ACdemo')) {
            return true; // Sprint 71.13: reading the real account (HQ's Test button) is safe; sending and buying stay captured
        }
        if (strtoupper($method) === 'GET' && $host === 'api.plivo.com' && filled(config('messaging.plivo.auth_id'))) {
            return true; // Sprint 73.1: the same for Plivo's account, application and numbers
        }
        if (strtoupper($method) === 'GET' && in_array($host, self::pricePageHosts(), true)) {
            return true; // Sprint 75.3: reading a portal's public price page for HQ's AI price check is safe
        }
        if ($host === 'api.stripe.com') {
            return str_starts_with((string) config('services.stripe.secret'), 'sk_test_'); // Stripe's own test mode is safe
        }

        return strtoupper($method) === 'GET' && in_array($host, self::READ_ONLY, true);
    }

    /**
     * What kind of message or call a request is, for "Messages sent".
     *
     * @param  array<mixed>  $payload
     */
    public static function kind(string $host, string $path, array $payload): string
    {
        $h = strtolower($host);
        $to = (string) ($payload['To'] ?? '');

        return match (true) {
            str_contains($h, 'twilio') => str_starts_with($to, 'whatsapp:') ? 'whatsapp' : 'sms',
            str_contains($h, 'stripe') => 'payment',
            str_contains($h, 'email.') && str_contains($h, 'amazonaws') => 'email',
            str_contains($h, 'googleapis') && str_contains($path, 'calendar'), str_contains($h, 'graph.microsoft.com') => 'calendar',
            (bool) preg_match('/vaultre|rexsoftware|rex\.|agentbox|eagle|mri/', $h) => 'crm',
            (bool) preg_match('/realestate|domain\.com|homely|listingloop|juwai|rea-|reagroup|allhomes|onthehouse/', $h) => 'portal',
            default => 'other',
        };
    }

    /**
     * Removes anything secret before a payload is stored.
     *
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    public static function redact(array $payload): array
    {
        foreach ($payload as $key => $value) {
            if (is_string($key) && preg_match('/pass|secret|token|key|auth|signature|card|cvc/i', $key) === 1) {
                $payload[$key] = '[hidden]';
            } elseif (is_array($value)) {
                $payload[$key] = self::redact($value);
            }
        }

        return $payload;
    }

    /**
     * The hosts of the portals' public price pages HQ entered (Sprint 75.3).
     *
     * @return list<string>
     */
    private static function pricePageHosts(): array
    {
        try {
            return array_values(array_filter(array_map(
                fn ($url) => strtolower((string) parse_url((string) $url, PHP_URL_HOST)),
                DB::table('portals')->whereNotNull('price_page_url')->pluck('price_page_url')->all(),
            )));
        } catch (\Throwable) {
            return [];
        }
    }
}
