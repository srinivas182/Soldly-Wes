<?php

namespace App\Providers;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiClients;
use App\Domain\Crm\Connectors\CrmConnectors;
use App\Domain\Demo\Demo;
use App\Domain\Demo\DemoAiClient;
use App\Domain\Demo\DemoCrmConnector;
use App\Domain\Demo\DemoFeedTransport;
use App\Domain\Demo\DemoHttpGuard;
use App\Domain\Demo\DemoMailTransport;
use App\Domain\Feeds\Transports\FeedTransports;
use App\Domain\Syndication\Connectors\ReaxmlFtpConnector;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

/**
 * Demo mode (Sprint 14.6). Does nothing unless SOLDLY_DEMO=true. Then every way SoldSolo talks to
 * the outside world is captured: email, web requests (Twilio, WhatsApp, portals, CRMs, calendars,
 * SES, live Stripe) and FTP or SFTP feeds. AI gives sample answers unless Bedrock is set up.
 */
class DemoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (! Demo::enabled()) {
            return;
        }
        Demo::assertAllowed();
        // Sprint 53.1: with SOLDLY_DEMO_REAL_EMAIL the demo mailer keeps a copy and hands real addresses to the
        // site's own mailer (Brevo, set in Admin > Integrations).
        $real = config('soldly.demo.real_email') && config('mail.default') !== 'demo' ? (string) config('mail.default') : null;
        config([
            'soldly.demo.mailer' => config('mail.default'), // the mailer chosen in Admin > Integrations (Sprint 53.2)
            'mail.default' => 'demo',
            'mail.mailers.demo' => ['transport' => 'demo', 'real' => $real],
            // Channels need settings to think they're set up; the guard stops anything leaving.
            'messaging.twilio.account_sid' => config('messaging.twilio.account_sid') ?: 'ACdemo00000000000000000000000000',
            'messaging.twilio.auth_token' => config('messaging.twilio.auth_token') ?: 'demo',
            'messaging.twilio.sms_from' => config('messaging.twilio.sms_from') ?: '+61400000000',
            'messaging.twilio.whatsapp_from' => config('messaging.twilio.whatsapp_from') ?: '+61400000000',
            'messaging.voice.shared_number' => config('messaging.voice.shared_number') ?: '+61291234567', // phone lines can be turned on and tried
            'settings.contracts.partner_email' => config('settings.contracts.partner_email') ?: 'contracts@wesgelong.example', // the contract bundle can be ordered (Sprint 17.1)
            'services.stripe.secret' => config('services.stripe.secret') ?: 'sk_demo',
            'services.stripe.key' => config('services.stripe.key') ?: 'pk_demo',
            // realestate.com.au and Domain answer through the guard, so listings show as live (20 Dec 2026).
            'syndication.rea.client_id' => config('syndication.rea.client_id') ?: 'demo',
            'syndication.rea.client_secret' => config('syndication.rea.client_secret') ?: 'demo',
            'syndication.domain.client_id' => config('syndication.domain.client_id') ?: 'demo',
            'syndication.domain.client_secret' => config('syndication.domain.client_secret') ?: 'demo',
        ]);
        if (! AiClients::real()) {
            $this->app->singleton(AiClient::class, fn (): AiClient => new DemoAiClient);
        }
    }

    public function boot(): void
    {
        if (! Demo::enabled()) {
            return;
        }
        Mail::extend('demo', function (array $config): DemoMailTransport {
            $real = is_string($config['real'] ?? null) && $config['real'] !== '' ? $config['real'] : null;

            return new DemoMailTransport($real !== null ? fn () => Mail::mailer($real)->getSymfonyTransport() : null);
        });
        Http::globalMiddleware(DemoHttpGuard::middleware());
        $this->app->afterResolving(FeedTransports::class, function (FeedTransports $transports): void {
            $transports->fake('sftp', new DemoFeedTransport);
            $transports->fake('ftps', new DemoFeedTransport);
        });
        $this->app->afterResolving(CrmConnectors::class, function (CrmConnectors $crms): void {
            foreach (CrmConnectors::KEYS as $key) {
                $crms->fake($key, new DemoCrmConnector($key));
            }
        });
        $this->app->afterResolving(ReaxmlFtpConnector::class, function (ReaxmlFtpConnector $connector): void {
            $connector->useUploader(function (array $settings, string $name, string $xml): void {
                (new DemoFeedTransport)->upload(['host' => (string) ($settings['host'] ?? '')], $name, $xml);
            });
        });
    }
}
