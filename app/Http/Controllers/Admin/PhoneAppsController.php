<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Mobile\AppLinks;
use App\Domain\Mobile\FcmClient;
use App\Domain\Mobile\Models\DeviceToken;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Phone apps (Sprint 15B.4): what is set up for the App Store and Google Play, the ids the
 * site needs for links to open the app, how many phones use it, and the store listing kit.
 * Super admins only. Keys and signing files never come here: they live in the server .env and
 * GitHub secrets.
 */
class PhoneAppsController extends Controller
{
    public function __construct(private readonly Settings $settings, private readonly AppLinks $links, private readonly AuditLogger $audit) {}

    public static function routes(): void
    {
        Route::middleware('platform:super_admin')->group(function (): void {
            Route::get('phone-apps', [self::class, 'index'])->name('phone-apps');
            Route::put('phone-apps', [self::class, 'update'])->name('phone-apps.update');
        });
    }

    public function index(FcmClient $fcm): Response
    {
        $phones = DeviceToken::query()->select('platform', DB::raw('count(*) as n'))->groupBy('platform')->pluck('n', 'platform');
        $site = (string) config('app.url');

        return Inertia::render('admin/phone-apps', [
            'ids' => [
                'app_id' => (string) ($this->settings->get(AppLinks::APP_ID) ?? config('services.mobile.app_id', '')),
                'android_sha256' => (string) ($this->settings->get(AppLinks::ANDROID_FINGERPRINTS) ?? config('services.mobile.android_sha256', '')),
                'apple_team_id' => (string) ($this->settings->get(AppLinks::APPLE_TEAM_ID) ?? config('services.mobile.apple_team_id', '')),
            ],
            'checks' => [
                ['label' => 'App id (the same in both stores)', 'ok' => $this->links->appId() !== null],
                ['label' => 'Android links open the app (signing key fingerprints)', 'ok' => $this->links->assetLinks() !== null],
                ['label' => 'iPhone links open the app (Apple Team ID)', 'ok' => $this->links->appleAssociation() !== null],
                ['label' => 'Phone notifications (Firebase service account in the server .env)', 'ok' => $fcm->enabled()],
            ],
            'phones' => ['ios' => (int) ($phones['ios'] ?? 0), 'android' => (int) ($phones['android'] ?? 0)],
            'kit' => self::kit(Brand::name(), $site),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'app_id' => ['nullable', 'string', 'max:150', 'regex:/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/i'],
            'android_sha256' => ['nullable', 'string', 'max:1000'],
            'apple_team_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{10}$/'],
        ], ['app_id.regex' => 'Use the reverse-domain form, e.g. au.com.soldly.app.', 'apple_team_id.regex' => 'The Apple Team ID is 10 letters and numbers.']);
        $old = [];
        foreach ([AppLinks::APP_ID => 'app_id', AppLinks::ANDROID_FINGERPRINTS => 'android_sha256', AppLinks::APPLE_TEAM_ID => 'apple_team_id'] as $key => $field) {
            $old[$field] = $this->settings->get($key);
            $value = trim((string) ($data[$field] ?? ''));
            $this->settings->set($key, $value === '' ? null : ($field === 'apple_team_id' ? strtoupper($value) : $value));
        }
        $this->audit->log('phone_apps.ids_updated', null, $old, array_map(fn ($v) => $v === null ? null : (string) $v, $data));

        return back()->with('status', 'Phone app details saved.');
    }

    /**
     * What both stores ask for, ready to copy. Privacy answers match what the app does: it shows the
     * website, so it handles the same data as the site; it adds only the phone's push token.
     *
     * @return array<string, mixed>
     */
    public static function kit(string $brand, string $site): array
    {
        return [
            'name' => $brand,
            'subtitle' => 'Sell, list and manage homes',
            'description' => "{$brand} for real estate agents, agencies and people selling their own home. Get new enquiries, inspection bookings and offers as they happen, run open homes with QR sign-in, follow up buyers, and manage your listings from your phone. Sign in with your {$brand} account.",
            'keywords' => 'real estate, agent, open home, inspection, private sale, listing, buyers, offers, CRM, Australia',
            'category' => 'Business',
            'support_url' => rtrim($site, '/').'/contact',
            'privacy_url' => rtrim($site, '/').'/privacy',
            'privacy' => [
                ['data' => 'Name, email address, phone number', 'why' => 'Your account and contacting buyers or sellers', 'linked' => true, 'tracking' => false],
                ['data' => 'Photos', 'why' => 'Listing photos you choose to upload', 'linked' => true, 'tracking' => false],
                ['data' => 'Messages and enquiries', 'why' => 'Conversations about homes', 'linked' => true, 'tracking' => false],
                ['data' => 'Device push token', 'why' => 'Sending your notifications', 'linked' => true, 'tracking' => false],
                ['data' => 'Crash and performance data', 'why' => 'Keeping the app working', 'linked' => false, 'tracking' => false],
            ],
            'screens' => ['Agent: My day', 'Agent: Inspections and QR sign-in', 'Agent: Buyer leads', 'Agency: Dashboard', 'Seller: My sale', 'Seller: Offers'],
            'review_notes' => 'Sign in with the reviewer account we provide in App Store Connect. Purchases are not made in the app; agencies and sellers buy plans and packages on the website. Deleting an account: Settings → Profile → Delete account.',
            'owner_steps' => [
                'Apple Developer Program for the business (AUD 149 a year) and Google Play Console (USD 25 once), in Wes\'s company name.',
                'Firebase project (free): add the Android and iPhone apps, then put google-services.json in GitHub secrets and the service account in the server .env.',
                'Android signing key: create the upload key once and keep it with the business, then add it to GitHub secrets.',
                'Fill in the ids on this page so links open the app.',
                'A reviewer account for Apple and Google (an agent at the demo agency).',
            ],
        ];
    }
}
