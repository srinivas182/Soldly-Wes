<?php

namespace App\Http\Middleware;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Move\Assist\SupportGrant;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Billing\Gst;
use App\Domain\Dashboard\MenuCounts;
use App\Domain\Ideas\Ideas;
use App\Domain\Identity\Area;
use App\Domain\Identity\AreaResolver;
use App\Domain\Marketing\Showcase\LiveDemo;
use App\Domain\Mcs\McsPartner;
use App\Domain\Seller\PrivateSelling;
use App\Domain\Shared\Features\FeatureManager;
use App\Domain\Shared\Security\Turnstile;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Site\MainSiteNav;
use App\Domain\Site\SiteBuilder;
use App\Domain\Site\SitePages;
use App\Domain\Sre\SrePartner;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Demo\DemoController;
use App\Models\User;
use App\Support\Brand;
use App\Support\NativeApp;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $currentAgency = app(CurrentAgency::class);
        $area = in_array($request->segment(1), ['agency', 'agent'], true) ? (string) $request->segment(1) : null;

        return [
            ...parent::share($request),
            'name' => config('soldly.brand.name', Brand::name()),
            // The site footer and brand details (Sprint 19.2).
            'brand' => fn () => self::brand(),
            // socialrealestate.ai as a separate partner business (Sprint 43.1).
            'srePartner' => fn () => SrePartner::info() + ['disclosure' => SrePartner::disclosure()],
            // GST Soldly adds to its own prices, as a percentage (0 when it doesn't charge GST; Sprint 38.4).
            'gstPercent' => fn () => Gst::charged() ? Gst::percent() : 0,
            // Inside the phone app (Sprint 15B.1): 'ios', 'android', or null on the website.
            'nativeApp' => NativeApp::is($request) ? (NativeApp::platform($request) ?? 'app') : null,
            // Website builder theme and menu for this site, once published (Sprint 19.4).
            'siteTheme' => function () use ($request) {
                $site = app(SitePages::class)->siteFor($request);

                return $site !== null ? app(SiteBuilder::class)->liveTheme($site) : null;
            },
            'siteMenu' => function () use ($request) {
                $site = app(SitePages::class)->siteFor($request);

                return $site !== null ? app(SiteBuilder::class)->menuPages($site) : [];
            },
            'auth' => [
                'user' => $user,
                'isPlatformStaff' => $user instanceof User && $user->isPlatformStaff(),
                'isSuperAdmin' => $user instanceof User && $user->isSuperAdmin(),
                'twoFactorEnabled' => $user instanceof User && $user->hasTwoFactorEnabled(),
                // Which agent tools are switched off for this agent (Sprint 33.9).
                // Soldly support working in an agency's back office (Sprint 34.5): the banner on every page.
                'support' => fn () => ($g = $request->attributes->get('support_grant')) instanceof SupportGrant
                    ? ['agency' => $g->agency?->name, 'until' => $g->access_until->toIso8601String()] : null,
                // What's new dot (Sprint 35.1): releases the person hasn't seen.
                'whatsNew' => fn () => $request->user() instanceof User && in_array($request->segment(1), ['agency', 'agent', 'seller'], true)
                    ? app(Ideas::class)->unread($request->user(), $request->segment(1) === 'seller' ? 'seller' : 'pro') : 0,
                // The MCS partner card (Sprint 35.3): agency and agent back offices only, when it's due.
                'mcsCard' => fn () => $request->user() instanceof User && in_array($request->segment(1), ['agency', 'agent'], true) && $request->attributes->get('support_grant') === null
                    ? app(McsPartner::class)->cardFor($request->user(), '/'.$request->path()) : null,
                'toolsOff' => fn () => $user instanceof User && $currentAgency->has() ? [
                    ...array_keys(array_filter(app(AgentTools::class)->forUser((int) $currentAgency->id(), $user->id), fn (bool $on) => ! $on)),
                    // and the features the agency's plan leaves out (Sprint 38.2)
                    ...array_values(array_filter(array_keys(AgentTools::PLAN_FEATURES), fn (string $f) => ! app(AgentTools::class)->planDefault((int) $currentAgency->id(), $f))),
                ] : [],
            ],
            'currentAgency' => fn () => $currentAgency->has() ? [
                'id' => $currentAgency->id(),
                'name' => $currentAgency->get()?->name,
                'role' => $currentAgency->role()?->value,
                'solo' => $currentAgency->get()?->isSolo() === true, // Sprint 69.2: hides the team and office pages
            ] : null,
            'agencies' => fn () => $user instanceof User
                ? $user->agencies()->orderBy('name')->get(['agencies.id', 'agencies.name'])
                    ->map(fn (Agency $agency) => ['id' => $agency->id, 'name' => $agency->name])->all()
                : [],
            'features' => fn () => app(FeatureManager::class)->all(),
            // The area Settings opens in: the last area the person used (Sprint 20.1).
            'betaFeedback' => (bool) config('soldly.beta.feedback'), // Sprint 22.4
            'settingsArea' => fn () => $user instanceof User ? $this->settingsArea($request, $user) : null,
            'areas' => fn () => $user instanceof User
                ? array_map(fn (Area $area) => ['key' => $area->value, 'label' => $area->label(), 'path' => $area->path()], app(AreaResolver::class)->available($user))
                : [],
            'storefront' => fn () => app(CurrentStorefront::class)->get()?->toPublicArray(),
            // Route list for server-side rendering (the browser gets it from @routes).
            'ziggy' => fn (): array => [...(new Ziggy)->toArray(), 'location' => $request->url()],
            'demo' => fn () => DemoController::shared(),
            // The notification bell and guided tours (Sprint 14.7).
            // The numbers on the back-office menu (Sprint 53.4).
            // Opening Bookings or the Pipeline clears its count; the minute refresh asks for the counts alone.
            'menuCounts' => function () use ($user, $area, $request): array {
                if ($user instanceof User && $request->segment(1) === 'admin') {
                    return app(MenuCounts::class)->for($user, 'admin'); // HQ's menu (Sprint 59.1)
                }
                // The seller's menu has counts too (Sprint 70.10): buyers waiting on Inbox, offers waiting on Offers.
                $menuArea = $area ?? ($request->segment(1) === 'seller' ? 'seller' : null);
                if (! $user instanceof User || $menuArea === null) {
                    return [];
                }
                $counts = app(MenuCounts::class);
                if ($request->isMethod('GET') && $request->header('X-Inertia-Partial-Data') === null) {
                    $counts->opened($user, $request->path());
                }

                return $counts->for($user, $menuArea);
            },
            // Sprint 54.4 (owner, 23 Dec 2026): the agency's AI credits, shown at the foot of the back-office menu.
            'aiCredits' => function () use ($user, $area, $currentAgency): ?array {
                $agencyId = $currentAgency->id();
                if (! $user instanceof User || $area === null || $agencyId === null) {
                    return null;
                }
                $s = app(AiCredits::class)->summary($agencyId);

                return ['left' => $s['left'], 'included' => $s['included'], 'used' => $s['used'], 'percent_used' => $s['percent_used'], 'href' => $area === 'agency' ? '/agency/ai-credits' : null];
            },
            'notificationsUnread' => fn () => $user instanceof User ? $user->unreadNotifications()->count() : 0,
            'toursSeen' => fn () => $user instanceof User ? $user->tours_seen ?? [] : [],
            'gnafCredit' => config('valuation.address.driver') === 'gnaf',
            'turnstileSiteKey' => fn () => app(Turnstile::class)->siteKey(),
            'flash' => [
                'status' => fn () => $request->hasSession() ? $request->session()->get('status') : null,
                // Shown as red and amber toasts (QA round 4); 'status' is the green one.
                'error' => fn () => $request->hasSession() ? $request->session()->get('error') : null,
                'warning' => fn () => $request->hasSession() ? $request->session()->get('warning') : null,
                'code_sent' => fn () => $request->hasSession() ? $request->session()->get('inspection_code_sent') : null,
                // The record a status is about, e.g. the package just added, so the page can open it (19 Dec 2026).
                'id' => fn () => $request->hasSession() ? $request->session()->get('flash_id') : null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function brand(): array
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
        $abn = config('soldly.legal.abn');
        $links = config('soldly.same_as', []);

        return [
            'name' => (string) config('soldly.brand.name', Brand::name()),
            'tagline' => (string) config('soldly.brand.tagline', ''),
            'abn' => is_string($abn) && $abn !== '' ? $abn : null,
            'email' => config('soldly.contact.enquiries_email'),
            'platformUrl' => $scheme.'://'.config('soldly.domains.platform'),
            'houseUrl' => $scheme.'://'.config('soldly.domains.house'),
            'developersUrl' => $scheme.'://'.config('soldly.domains.developers'),
            'social' => is_array($links) ? array_values(array_filter($links, 'is_string')) : [],
            'mainPages' => MainSiteNav::available(), // main-site pages built so far (Sprint 29.2)
            'directoryOpen' => app(AgentDirectory::class)->isOpen(), // "Find a Soldly agency" once 10 are listed (Sprint 52.4)
            'sellersOpen' => app(PrivateSelling::class)->open(), // "Homes for sale" in the main menu (Sprint 70.8)
            'demoUrl' => app(LiveDemo::class)->url(), // "Book a demo": HQ's GoHighLevel or Calendly page, or /demo (Sprint 52.4)
        ];
    }

    /**
     * Remembers the last back-office area this person opened, so Settings opens inside it with
     * the same menu, and falls back to their home area. Only areas they can use are returned.
     */
    private function settingsArea(Request $request, User $user): string
    {
        $resolver = app(AreaResolver::class);
        $segment = $request->segment(1);
        $area = is_string($segment) ? Area::tryFrom($segment) : null;
        if ($area !== null && $resolver->canUse($user, $area) && $request->hasSession()) {
            $request->session()->put('settings_area', $area->value);

            return $area->value;
        }
        $last = $request->hasSession() ? Area::tryFrom((string) $request->session()->get('settings_area')) : null;

        return $last !== null && $resolver->canUse($user, $last) ? $last->value : $resolver->home($user)->value;
    }
}
