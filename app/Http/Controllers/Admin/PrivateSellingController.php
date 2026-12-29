<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Leads\AssistedLeadFees;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Seller\HqFollowUp;
use App\Domain\Seller\HqPrivateSelling;
use App\Domain\Seller\HqSellers;
use App\Domain\Seller\PrivateSelling;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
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
    public function portals(HqFollowUp $followUp): Response
    {
        return Inertia::render('admin/private-portal-failures', ['failures' => $followUp->portalFailures()]);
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
