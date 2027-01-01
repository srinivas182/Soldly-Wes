<?php

namespace App\Providers;

use App\Domain\Agent\Calendar\CalendarProviders;
use App\Domain\Agent\Models\Task;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiClients;
use App\Domain\Billing\Events\OrderPaid;
use App\Domain\Billing\Events\OrderRefunded;
use App\Domain\Billing\Stripe\Handlers\ChargeRefunded;
use App\Domain\Billing\Stripe\Handlers\CheckoutCompleted;
use App\Domain\Billing\Stripe\Handlers\ConnectAccountChanged;
use App\Domain\Billing\Stripe\Handlers\InvoicePaid;
use App\Domain\Billing\Stripe\Handlers\InvoicePaymentFailed;
use App\Domain\Billing\Stripe\Handlers\SubscriptionChanged;
use App\Domain\Billing\Stripe\StripeEventRouter;
use App\Domain\Cells\DirectorySync;
use App\Domain\Compliance\Contracts\ContractBundles;
use App\Domain\Contact\Models\Contact;
use App\Domain\Copilot\Transcribe\AwsTranscribe;
use App\Domain\Copilot\Transcribe\FallbackTranscriber;
use App\Domain\Copilot\Transcribe\NoTranscriber;
use App\Domain\Copilot\Transcribe\OpenAiTranscribe;
use App\Domain\Copilot\Transcribe\Transcriber;
use App\Domain\Crm\Connectors\CrmConnectors;
use App\Domain\Crm\CrmEvents;
use App\Domain\Feeds\Transports\FeedTransports;
use App\Domain\Geo\Address\AddressfinderLookup;
use App\Domain\Geo\Address\AddressLookup;
use App\Domain\Geo\Address\GnafAddressLookup;
use App\Domain\Geo\Address\ResilientAddressLookup;
use App\Domain\Geo\Address\SuburbAddressLookup;
use App\Domain\Identity\AccountEmails;
use App\Domain\Identity\Devices\Devices;
use App\Domain\Leads\Models\PipelineActivity;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Media\LocalMediaStore;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Media\SpacesMediaStore;
use App\Domain\Listing\Reels\FfmpegReelRenderer;
use App\Domain\Listing\Reels\ReelRenderer;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Marketplace\HelpWork;
use App\Domain\Messaging\Mail\BrevoTransport;
use App\Domain\Network\Stripe\NetworkStripeEvents;
use App\Domain\Partners\PartnerStripeEvents;
use App\Domain\PropertyCard\PropertyCards;
use App\Domain\Seller\Checkout\ApplyPaidPackage;
use App\Domain\Seller\Credits\PackageCredits;
use App\Domain\Seller\Portals\PortalExtras;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Features\FeatureManager;
use App\Domain\Shared\Files\SpacesAdapter;
use App\Domain\Shared\Mail\MailBrand;
use App\Domain\Shared\Mail\PersonalMailChannel;
use App\Domain\Shared\Notifications\InAppNotifications;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Shared\Search\Meilisearch;
use App\Domain\Shared\Security\ClamAvScanner;
use App\Domain\Shared\Security\Events\UploadBlocked;
use App\Domain\Shared\Security\NoVirusScanner;
use App\Domain\Shared\Security\SecurityAlerts;
use App\Domain\Shared\Security\UploadScanner;
use App\Domain\Shared\Security\VirusScanner;
use App\Domain\Shared\Tenancy\AgencyLock;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Site\Requests\WebsiteRequests;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Valuation\EstimateService;
use App\Domain\Valuation\Providers\DomainPriceEstimator;
use App\Domain\Valuation\Providers\SuburbMedianEstimator;
use App\Domain\Vault\ClamdScanner;
use App\Domain\Vault\DocumentScanner;
use App\Domain\Vault\NullScanner;
use App\Domain\Verification\DocumentCheck;
use App\Domain\Verification\HostedDocumentCheck;
use App\Domain\Voice\PrivateLines;
use App\Http\Controllers\Settings\PhoneNotificationsController;
use App\Models\User;
use App\Support\ErrorAlerts;
use App\Support\SafeSsrGateway;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Inertia\Ssr\Gateway;
use League\Flysystem\Filesystem;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // A misbehaving SSR server falls back to browser rendering instead of a 500 (Sprint 18.12).
        $this->app->singleton(Gateway::class, SafeSsrGateway::class);
        $this->app->scoped(CurrentAgency::class);
        // Sprint 62.1: uploads are checked; ClamAV scans them when CLAMD_SOCKET is set (as for the vault).
        $this->app->singleton(VirusScanner::class, fn (): VirusScanner => filled(config('compliance.vault.clamd'))
            ? new ClamAvScanner((string) config('compliance.vault.clamd'), (int) config('soldly.security.clamd_timeout'))
            : new NoVirusScanner);
        $this->app->bind(UploadScanner::class, fn ($app): UploadScanner => new UploadScanner($app->make(VirusScanner::class), (bool) config('soldly.security.virus_scan_fail_open'), (int) config('soldly.security.clamd_max_bytes')));
        // Every email greets the person by name (Sprint 53.7).
        $this->app->bind(MailChannel::class, PersonalMailChannel::class);
        $this->app->singleton(MailBrand::class); // whose look an email carries (agency or platform)
        $this->app->singleton(FeedTransports::class);
        $this->app->singleton(CrmConnectors::class); // tests swap in fake CRMs (Sprint 14)
        $this->app->singleton(CalendarProviders::class); // tests swap in fake calendars (Sprint 14.4)
        $this->app->singleton(Transcriber::class, fn (): Transcriber => self::transcriber()); // voice (Sprint 14.5, 50.12)
        $this->app->scoped(CurrentStorefront::class);
        $this->app->scoped(Seo::class);
        $this->app->scoped(FeatureManager::class);
        $this->app->singleton(Outbox::class);
        $this->app->bind(ReelRenderer::class, FfmpegReelRenderer::class); // listing reels (Sprint 16.4); tests swap in a fake
        $this->app->bind(DocumentCheck::class, HostedDocumentCheck::class);
        $this->app->bind(DocumentScanner::class, fn (): DocumentScanner => filled(config('compliance.vault.clamd'))
            ? new ClamdScanner((string) config('compliance.vault.clamd'))
            : new NullScanner);
        $this->registerValuation();
        $this->app->singleton(AiClient::class, fn (): AiClient => AiClients::make()); // Bedrock, Claude API or none (Sprint 28.1)
        $this->app->singleton(MediaStore::class, fn (): MediaStore => config('listing.store') === 'spaces'
            ? new SpacesMediaStore(
                (string) config('listing.spaces.bucket'),
                (string) config('listing.spaces.region'),
                (string) config('listing.spaces.key'),
                (string) config('listing.spaces.secret'),
                (string) config('listing.spaces.endpoint'),
            )
            : new LocalMediaStore);
        $this->app->singleton(StripeEventRouter::class, function (): StripeEventRouter {
            $router = new StripeEventRouter;
            $router->on(['checkout.session.completed', 'checkout.session.async_payment_succeeded'], CheckoutCompleted::class);
            $router->on(['charge.refunded'], ChargeRefunded::class);
            $router->on(['charge.refunded'], PartnerStripeEvents::class); // Sprint 40.2: refunds reverse commission
            $router->on(['customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted'], SubscriptionChanged::class);
            $router->on(['invoice.paid'], InvoicePaid::class);
            $router->on(['invoice.payment_failed'], InvoicePaymentFailed::class);
            $router->on(['account.updated', 'account.application.deauthorized'], ConnectAccountChanged::class);
            $router->on(['checkout.session.completed', 'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted', 'invoice.payment_failed'], NetworkStripeEvents::class); // Sprint 18.1

            return $router;
        });
    }

    /**
     * Address lookup and price estimate providers, in the order set in config/valuation.php.
     */
    private function registerValuation(): void
    {
        $this->app->bind(AddressLookup::class, function ($app): AddressLookup {
            $drivers = array_unique([(string) config('valuation.address.driver'), (string) config('valuation.address.fallback'), 'suburbs']);
            $providers = [];
            foreach ($drivers as $driver) {
                $provider = match ($driver) {
                    'gnaf' => $app->make(Meilisearch::class)->configured() ? $app->make(GnafAddressLookup::class) : null,
                    'addressfinder' => filled(config('valuation.address.addressfinder.key')) ? $app->make(AddressfinderLookup::class) : null,
                    'suburbs' => $app->make(SuburbAddressLookup::class),
                    default => null,
                };
                if ($provider !== null) {
                    $providers[] = $provider;
                }
            }

            return new ResilientAddressLookup($providers);
        });

        $this->app->bind(EstimateService::class, function ($app): EstimateService {
            $estimators = [];
            foreach ((array) config('valuation.estimators') as $name) {
                $estimator = match ($name) {
                    'domain' => $app->make(DomainPriceEstimator::class),
                    'suburb_median' => $app->make(SuburbMedianEstimator::class),
                    default => null,
                };
                if ($estimator !== null) {
                    $estimators[] = $estimator;
                }
            }

            return new EstimateService($estimators);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Sprint 49.2b: the database lock per agency (off unless AGENCY_DB_LOCK is observe or on).
        $this->app->singleton(AgencyLock::class);
        $this->app->make(AgencyLock::class)->register();

        // Sprint 49.3: keep this cell's entries in the cell directory.
        $this->app->make(DirectorySync::class)->register();

        // Behind the Docker edge server (Caddy), trust its forwarded headers so links, redirects
        // and secure cookies use https and the visitor's real address (Sprint 18.7).
        $proxies = trim((string) config('soldly.trusted_proxies'));
        if ($proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $proxies)))));
            // Only the headers the edge server sets. X-Forwarded-Prefix is never trusted: a visitor
            // could send it to change the links SoldSolo writes, such as password reset links (Sprint 22.1).
            TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO);
        }
        // Sprint 49.1: the 'spaces' disk driver (DigitalOcean Spaces), for files shared by several app servers.
        Storage::extend('spaces', function ($app, array $config) {
            $adapter = new SpacesAdapter(
                bucket: (string) $config['bucket'], key: (string) $config['key'], secret: (string) $config['secret'],
                region: (string) ($config['region'] ?? 'syd1'), root: (string) ($config['root'] ?? ''), endpoint: (string) ($config['endpoint'] ?? ''),
                publicUrl: (string) ($config['url'] ?? ''), defaultVisibility: (string) ($config['visibility'] ?? 'private'),
            );

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });
        Event::listen(NotificationSent::class, [InAppNotifications::class, 'handle']); // the notification bell (Sprint 14.7)
        Event::listen(Logout::class, fn () => PhoneNotificationsController::forgetThisPhone()); // signing out on a phone stops its push (Sprint 15B.2)
        $this->registerSecurityAudit();
        Mail::extend('brevo', fn (array $config) => new BrevoTransport((string) ($config['key'] ?? config('mail.mailers.brevo.key')))); // Sprint 28.1
        AccountEmails::register(); // SoldSolo's own wording for email confirmation and password reset (Sprint 26.2)
        // A background job that gives up for good is an error too (Sprint 22.3).
        Queue::failing(fn (JobFailed $event) => ErrorAlerts::report($event->exception, 'Background job failed', $event->job->resolveName()));
        $this->registerGates();
        $this->registerRateLimits();
        // Contacts, prospects and pipeline notes feed the agency's CRM (Sprint 14).
        Contact::observe(CrmEvents::class);
        PipelineDeal::observe(CrmEvents::class);
        PipelineActivity::observe(CrmEvents::class);
        Task::observe(CrmEvents::class);
    }

    /**
     * Public forms (enquiries, estimates, sign-ups): a few a minute and a daily cap per IP.
     */
    private function registerRateLimits(): void
    {
        RateLimiter::for('public-forms', fn (Request $request): array => [
            Limit::perMinute(5)->by('pf-m:'.$request->ip()),
            Limit::perDay(50)->by('pf-d:'.$request->ip()),
        ]);

        // Price estimates cost money per call: a few a minute and 20 a day per IP.
        RateLimiter::for('estimates', fn (Request $request): array => [
            Limit::perMinute(5)->by('est-m:'.$request->ip()),
            Limit::perDay(20)->by('est-d:'.$request->ip()),
        ]);

        // Address suggestions while typing.
        // The copilot (Sprint 14.5): generous for an agent at work, tight enough to stop a runaway script.
        RateLimiter::for('copilot', fn (Request $request): Limit => Limit::perMinute(30)->by('copilot:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('address-lookup', fn (Request $request): Limit => Limit::perMinute(60)->by('addr:'.$request->ip()));

        // Listing Studio autosave: generous, since every change saves.
        RateLimiter::for('studio', fn (Request $request): Limit => Limit::perMinute(120)->by('studio:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Seller checkout and promo code checks: enough to change one's mind, not to guess codes.
        RateLimiter::for('checkout', fn (Request $request): array => [
            Limit::perMinute(20)->by('co-m:'.($request->user()?->getAuthIdentifier() ?? $request->ip())),
            Limit::perHour(100)->by('co-h:'.($request->user()?->getAuthIdentifier() ?? $request->ip())),
        ]);
    }

    /**
     * Sign-ins, sign-outs, failed attempts and other security events go to the audit trail.
     */
    private function registerSecurityAudit(): void
    {
        Event::listen(OrderPaid::class, ApplyPaidPackage::class);
        User::deleting(fn (User $user) => app(PropertyCards::class)->forgetOwner($user)); // Sprint 72.1: a closed account takes every card file with it
        Event::listen(OrderPaid::class, fn (OrderPaid $event) => app(HelpWork::class)->orderPaid($event->order));
        Event::listen(OrderPaid::class, fn (OrderPaid $event) => app(ContractBundles::class)->orderPaid($event->order)); // Sprint 17.1
        Event::listen(OrderPaid::class, fn (OrderPaid $event) => app(PackageCredits::class)->paid($event->order)); // Sprint 30.3
        Event::listen(OrderRefunded::class, fn (OrderRefunded $event) => app(PackageCredits::class)->refunded($event->refund)); // Sprint 30.3
        Event::listen(OrderPaid::class, fn (OrderPaid $event) => app(WebsiteRequests::class)->paid($event->order)); // Sprint 30.4
        Event::listen(OrderPaid::class, fn (OrderPaid $event) => app(PortalExtras::class)->paid($event->order)); // Sprint 71.3
        Event::listen(OrderPaid::class, fn (OrderPaid $event) => app(PrivateLines::class)->paid($event->order)); // Sprint 71.11: more minutes and texts
        Event::listen(OrderRefunded::class, fn (OrderRefunded $event) => app(WebsiteRequests::class)->refunded($event->refund)); // Sprint 30.4

        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
                app(AuditLogger::class)->log('auth.login', $event->user, [], [], $event->user);
                if ($event->guard === 'web') {
                    app(Devices::class)->signedIn($event->user, request()); // Sprint 62.2: devices and new-device emails
                }
            }
        });

        Event::listen(function (Logout $event): void {
            if ($event->user instanceof User) {
                app(AuditLogger::class)->log('auth.logout', $event->user, [], [], $event->user);
            }
        });

        Event::listen(function (Failed $event): void {
            $user = $event->user instanceof User ? $event->user : null;
            $email = $event->credentials['email'] ?? null;

            app(AuditLogger::class)->log(
                ! empty($event->credentials['two_factor']) ? 'auth.two_factor_failed' : 'auth.failed',
                $user,
                [],
                ['email' => is_string($email) ? $email : null],
                $user,
            );
            app(SecurityAlerts::class)->failedSignIn(is_string($email) ? $email : null, request()->ip()); // Sprint 62.2
        });

        Event::listen(function (Lockout $event): void {
            $email = $event->request->string('email')->toString();
            app(AuditLogger::class)->log('auth.lockout', null, [], ['email' => $email]);
            app(SecurityAlerts::class)->raise('lockout', "Sign-in to {$email} was locked after too many attempts (IP {$event->request->ip()}).", "lockout:{$email}"); // Sprint 62.2
        });

        // Sprint 62.2: HQ hears about blocked uploads.
        Event::listen(function (UploadBlocked $event): void {
            $d = $event->details;
            app(SecurityAlerts::class)->raise('upload_blocked', 'Blocked "'.($d['file'] ?? '?').'" on '.($d['path'] ?? '?').': '.($d['detail'] ?? '').' (IP '.request()->ip().').', 'upload:'.request()->ip());
        });

        Event::listen(function (PasswordReset $event): void {
            if ($event->user instanceof User) {
                app(AuditLogger::class)->log('auth.password_reset', $event->user, [], [], $event->user);
                app(Devices::class)->signOutEverywhere($event->user); // Sprint 62.2: a new password signs every device out
            }
        });

        Event::listen(function (Verified $event): void {
            if ($event->user instanceof User) {
                app(AuditLogger::class)->log('auth.email_verified', $event->user, [], [], $event->user);
            }
        });
    }

    private function registerGates(): void
    {
        Gate::before(fn (User $user): ?bool => $user->isSuperAdmin() ? true : null);

        Gate::define('access-admin', fn (User $user): bool => $user->isPlatformStaff());

        Gate::define('manage-agency-team', fn (User $user): bool => app(CurrentAgency::class)->role()?->canManageTeam() ?? false);

        Gate::define('manage-agency-settings', fn (User $user): bool => app(CurrentAgency::class)->role()?->canManageSettings() ?? false);

        Gate::define('manage-agency-billing', fn (User $user): bool => app(CurrentAgency::class)->role()?->canManageBilling() ?? false);
    }

    /** Voice: OpenAI first, then Amazon Transcribe in Sydney (owner decision, 20 Dec 2026), or one of them, or none. */
    private static function transcriber(): Transcriber
    {
        $openai = new OpenAiTranscribe((string) config('copilot.transcribe.openai.key'), (string) config('copilot.transcribe.openai.base_url'),
            (string) config('copilot.transcribe.openai.model'), app('cache')->store());
        $aws = new AwsTranscribe((string) config('copilot.transcribe.region'), (string) config('copilot.transcribe.bucket'), (string) config('copilot.transcribe.key'), (string) config('copilot.transcribe.secret'));

        return match (config('copilot.transcribe.driver')) {
            'auto' => new FallbackTranscriber(['openai' => $openai, 'aws' => $aws]),
            'openai' => $openai,
            'aws' => $aws,
            default => new NoTranscriber,
        };
    }
}
