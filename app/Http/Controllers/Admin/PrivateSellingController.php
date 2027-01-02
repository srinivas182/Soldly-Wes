<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\Gst;
use App\Domain\Leads\AssistedLeadFees;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Seller\HqFollowUp;
use App\Domain\Seller\HqLeadCopies;
use App\Domain\Seller\HqPrivateListings;
use App\Domain\Seller\HqPrivateSelling;
use App\Domain\Seller\HqSellers;
use App\Domain\Seller\Portals\PortalPrice;
use App\Domain\Seller\Portals\PortalPriceCheck;
use App\Domain\Seller\PrivateSelling;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Voice\PrivateLines;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Private selling (Sprint 69.5): one desk for the home owners Soldly sells to directly. */
class PrivateSellingController extends Controller
{
    public static function routes(): void
    {
        Route::get('private-selling', [self::class, 'index'])->name('private-selling');
        // Opening or closing private selling changes the public site and checkout: super admins only, password confirmed.
        Route::put('private-selling/open', [self::class, 'open'])->middleware(['platform:super_admin', 'password.confirm'])->name('private-selling.open');
        Route::get('private-selling/sellers', [self::class, 'sellers'])->name('private-selling.sellers');
        Route::get('private-selling/sellers/{seller}', [self::class, 'seller'])->whereNumber('seller')->name('private-selling.seller');
        Route::get('private-selling/assisted', [self::class, 'assisted'])->name('private-selling.assisted');
        // Sprint 70.1: money, so super admins decide on lead fee credits.
        Route::post('private-selling/assisted/credits/{offer}', [self::class, 'decideCredit'])->whereNumber('offer')->middleware('platform:super_admin')->name('private-selling.assisted.credit');
        Route::get('private-selling/follow-up', [self::class, 'followUp'])->name('private-selling.follow-up');
        Route::post('private-selling/follow-up/{enquiry}/remind', [self::class, 'remind'])->whereNumber('enquiry')->middleware('throttle:30,1')->name('private-selling.follow-up.remind');
        Route::get('private-selling/portals', [self::class, 'portals'])->name('private-selling.portals');
        Route::get('private-selling/numbers', [self::class, 'numbers'])->name('private-selling.numbers'); // Sprint 71.5
        // Sprint 71.3: what an extra portal costs a private seller; money, so super admins change it.
        Route::put('private-selling/portal-prices', [self::class, 'portalPrices'])->middleware('platform:super_admin')->name('private-selling.portal-prices');
        PortalPricesController::routes(); // Sprint 75.3: spreadsheet upload and the AI price check
        // Sprint 70.8: every private listing with its buyer leads, and HQ's copy of each lead.
        Route::get('private-selling/live', [self::class, 'live'])->name('private-selling.live');
        Route::put('private-selling/lead-copies', [self::class, 'leadCopies'])->middleware('platform:super_admin')->name('private-selling.lead-copies');
        // The rest open the page that already does the work, filtered to private sellers.
        foreach ([
            'listings' => '/admin/approvals',
            'questions' => '/admin/enquiries?type=seller',
            'orders' => '/admin/billing?view=payments&filter=private',
            'settings' => '/admin/pricing',
        ] as $page => $to) {
            Route::redirect("private-selling/{$page}", $to)->name("private-selling.{$page}");
        }
    }

    /** Every private seller's number with this month's minutes, texts and cost (Sprint 71.5). */
    public function numbers(PrivateLines $lines): Response
    {
        $rows = $lines->costs();

        return Inertia::render('admin/private-numbers', [
            'numbers' => $rows,
            'total_usd' => round(array_sum(array_column($rows, 'cost_usd')), 2),
            'prices' => (array) config('messaging.voice.costs_usd'),
            'packages' => SellerPackage::query()->whereNull('storefront_id')->where('is_addon', false)->ordered()->get(['name', 'line_minutes_month', 'line_texts_month'])
                ->map(fn (SellerPackage $p) => ['name' => $p->name, 'minutes' => $p->line_minutes_month, 'texts' => $p->line_texts_month])->values(),
        ]);
    }

    public function index(Request $request, HqPrivateSelling $desk, PrivateSelling $selling): Response
    {
        return Inertia::render('admin/private-selling', [
            ...$desk->overview(),
            'open' => $selling->open(),
            'canSwitch' => $request->user()?->isSuperAdmin() === true,
        ]);
    }

    /** Every home owner selling with us directly, newest first (Sprint 69.6). */
    public function sellers(Request $request, HqSellers $sellers): Response
    {
        $q = trim((string) $request->query('q', ''));
        $stage = (string) $request->query('stage', '');
        $stage = ListingStatus::tryFrom($stage) !== null ? $stage : '';

        return Inertia::render('admin/private-sellers', [
            'sellers' => $sellers->list($q, $stage),
            'filters' => ['q' => $q, 'stage' => $stage],
            'stages' => collect([ListingStatus::Draft, ListingStatus::PendingApproval, ListingStatus::Active, ListingStatus::UnderOffer, ListingStatus::Sold, ListingStatus::Withdrawn])
                ->map(fn (ListingStatus $s) => ['value' => $s->value, 'label' => $s->label()])->values()->all(),
        ]);
    }

    /** One seller's whole story: listings, orders, assisted requests and questions (Sprint 69.6). */
    public function seller(int $seller, HqSellers $sellers): Response
    {
        $user = User::query()->findOrFail($seller);
        abort_unless(Listing::acrossAgencies()->whereNull('agency_id')->where('seller_id', $user->id)->exists(), 404);

        return Inertia::render('admin/private-seller', $sellers->show($user));
    }

    /** Home owners who asked for an agent, and the agencies connected to them (Sprint 69.6). */
    public function assisted(Request $request, HqSellers $sellers): Response
    {
        $filter = (string) $request->query('show', '');
        $filter = in_array($filter, ['nobody', 'waiting', 'connected', 'closed'], true) ? $filter : '';
        $q = trim((string) $request->query('q', ''));

        return Inertia::render('admin/assisted-sellers', [
            'requests' => $sellers->assisted($filter, $q),
            'counts' => $sellers->assistedCounts(),
            'filters' => ['show' => $filter, 'q' => $q],
            'credits' => $sellers->creditRequests(),
            'canDecide' => $request->user()?->isSuperAdmin() === true,
        ]);
    }

    /** Credit an agency's lead fee (and offer the seller to other agents again), or let it stand (Sprint 70.1). */
    public function decideCredit(Request $request, int $offer, AssistedLeadFees $fees): RedirectResponse
    {
        $data = $request->validate(['credit' => ['required', 'boolean']]);
        $user = $request->user();
        abort_if($user === null, 403);
        $fees->decide(AppraisalMatchAgent::query()->findOrFail($offer), (bool) $data['credit'], $user);

        return back()->with('status', $data['credit']
            ? 'Fee credited. It comes off the agency’s next invoice, and the seller has been offered to other agents.'
            : 'The fee stands. The agency can see your decision.');
    }

    /** Buyers waiting on private sellers for over a day (Sprint 69.7). */
    public function followUp(Request $request, HqFollowUp $followUp): Response
    {
        $show = $request->query('show') === 'call' ? 'call' : '';

        return Inertia::render('admin/buyer-follow-up', [
            'enquiries' => $followUp->list($show),
            'counts' => $followUp->counts(),
            'show' => $show,
            'remindAfter' => HqFollowUp::REMIND_AFTER_HOURS,
            'callAfter' => HqFollowUp::CALL_AFTER_HOURS,
        ]);
    }

    /** "Remind the seller now" for one enquiry on an HQ listing. */
    public function remind(int $enquiry, HqFollowUp $followUp): RedirectResponse
    {
        $model = $followUp->waiting()->findOrFail($enquiry);

        return back()->with('status', $followUp->remindNow($model)
            ? 'Reminder sent. The seller has an email with a link to reply.'
            : 'This listing has no seller to remind. Reply to the buyer from Enquiries.');
    }

    /** HQ's portal ads that a portal rejected, with what to fix (Sprint 69.7). */
    /** Every private listing with how many buyer leads it has had (Sprint 70.8). */
    public function live(Request $request, HqPrivateListings $listings, HqLeadCopies $copies): Response
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $status = (string) $request->query('status', '');
        $status = in_array(ListingStatus::tryFrom($status), HqPrivateListings::STATUSES, true) ? $status : '';

        return Inertia::render('admin/private-listings', [
            'listings' => $listings->list($q, $status),
            'totals' => $listings->totals(),
            'filters' => ['q' => $q, 'status' => $status],
            'statuses' => array_map(fn (ListingStatus $s) => ['value' => $s->value, 'label' => $s->label()], HqPrivateListings::STATUSES),
            'copies' => ['on' => $copies->on(), 'email' => $copies->email()],
            'canChange' => $request->user()?->isSuperAdmin() === true,
        ]);
    }

    /** Where HQ's copy of each private listing lead goes, or off (Sprint 70.8). Super admins only. */
    public function leadCopies(Request $request, HqLeadCopies $copies): RedirectResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean'], 'email' => ['required', 'email:rfc', 'max:190']], ['email.required' => 'Enter the email address for lead copies.']);
        $copies->set((bool) $data['on'], (string) $data['email']);

        return back()->with('status', $data['on'] ? 'Lead copies go to '.$data['email'].'.' : 'Lead copies are off.');
    }

    public function portals(HqFollowUp $followUp): Response
    {
        $optional = (array) config('soldly.private_portals.optional');

        return Inertia::render('admin/private-portal-failures', [
            'failures' => $followUp->portalFailures(),
            // Sprint 71.3: HQ's price table for extra portals.
            'prices' => PortalPrice::query()->orderBy('portal_key')->orderBy('postcode_from')->orderBy('price_from')->get()
                ->map(fn (PortalPrice $p) => $p->only(['id', 'portal_key', 'postcode_from', 'postcode_to', 'price_from', 'price_to', 'package_slug', 'amount_cents', 'note']))->values(),
            'priceable' => Portal::query()->whereIn('key', $optional)->orderBy('sort_order')->get()->map(fn (Portal $p) => [
                'key' => $p->key, 'name' => $p->name,
                // Sprint 75.3: the public price page the AI check reads, and when this portal's prices were last checked.
                'price_page_url' => $p->getAttribute('price_page_url'),
                'checked' => ($at = PortalPrice::query()->where('portal_key', $p->key)->max('checked_at') ?? $p->getAttribute('prices_checked_at')) === null ? null
                    : Carbon::parse($at)->setTimezone('Australia/Sydney')->format('j M Y'),
            ])->values(),
            'suggestions' => app(PortalPriceCheck::class)->pending(), // Sprint 75.3
            'packages' => SellerPackage::query()->whereHas('storefront', fn ($q) => $q->where('is_house', true))->where('is_addon', false)->orderBy('sort_order')->get(['slug', 'name'])
                ->map(fn (SellerPackage $p) => ['slug' => $p->slug, 'name' => $p->name])->values(),
            'gst_percent' => Gst::percent(),
        ]);
    }

    /** Sprint 71.3: replace HQ's price table for extra portals. */
    public function portalPrices(Request $request): RedirectResponse
    {
        $optional = (array) config('soldly.private_portals.optional');
        $data = $request->validate([
            'rows' => ['present', 'array', 'max:500'],
            'rows.*.portal_key' => ['required', 'string', Rule::in($optional)],
            'rows.*.postcode_from' => ['nullable', 'integer', 'between:200,9999'],
            'rows.*.postcode_to' => ['nullable', 'integer', 'between:200,9999', 'gte:rows.*.postcode_from'],
            'rows.*.price_from' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'rows.*.price_to' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'rows.*.package_slug' => ['nullable', 'string', 'max:60'],
            'rows.*.amount_cents' => ['required', 'integer', 'min:0', 'max:10000000'],
            'rows.*.note' => ['nullable', 'string', 'max:200'],
        ], [
            'rows.*.amount_cents.required' => 'Every row needs a price.',
            'rows.*.postcode_to.gte' => 'The last postcode must come after the first.',
        ]);
        DB::transaction(function () use ($data): void {
            PortalPrice::query()->delete();
            foreach ($data['rows'] as $row) {
                PortalPrice::query()->create($row)->forceFill(['checked_at' => now()])->save(); // a saved rate card counts as checked (Sprint 75.3)
            }
        });
        app(AuditLogger::class)->log('private_selling.portal_prices', null, [], ['rows' => count($data['rows'])], $request->user());

        return back()->with('status', 'portal-prices-saved');
    }

    public function open(Request $request, PrivateSelling $selling): RedirectResponse
    {
        $data = $request->validate(['open' => ['required', 'boolean']]);
        $user = $request->user();
        abort_if($user === null, 403);
        $selling->set((bool) $data['open'], $user);

        return back()->with('status', $data['open'] ? 'private-selling-opened' : 'private-selling-closed');
    }
}
