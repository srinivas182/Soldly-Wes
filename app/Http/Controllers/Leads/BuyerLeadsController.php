<?php

namespace App\Http\Controllers\Leads;

use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\AttendeeNotes;
use App\Domain\Inspection\InspectionAccess;
use App\Domain\Leads\BuyerLeads;
use App\Domain\Leads\BuyerStages;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Buyer leads across listings, with the per-listing report and the seller's name switch (Sprint 47.4). */
class BuyerLeadsController extends Controller
{
    public function __construct(private readonly InspectionAccess $access, private readonly BuyerLeads $leads, private readonly AuditLogger $audit) {}

    public static function routes(string $area): void
    {
        Route::get('buyer-leads', [self::class, 'index'])->defaults('area', $area)->name('buyer-leads.index');
        Route::get('buyer-leads/listings/{listing}/report.pdf', [self::class, 'pdf'])->defaults('area', $area)->where('listing', '[0-9a-z]{26}')->middleware('throttle:30,1')->name('buyer-leads.pdf');
        if ($area !== 'seller') {
            Route::get('buyer-leads/listings/{listing}/buyers.csv', [self::class, 'csv'])->defaults('area', $area)->where('listing', '[0-9a-z]{26}')->middleware('throttle:20,1')->name('buyer-leads.csv');
            Route::put('buyer-leads/listings/{listing}/seller-names', [self::class, 'sellerNames'])->defaults('area', $area)->where('listing', '[0-9a-z]{26}')->name('buyer-leads.seller-names');
            Route::post('buyer-leads/{enquiry}/stage', [self::class, 'stage'])->defaults('area', $area)->whereNumber('enquiry')->name('buyer-leads.stage'); // Sprint 50.5
        }
    }

    public function index(Request $request): Response
    {
        $area = $this->area($request);
        $user = $this->authUser($request);
        $listings = $this->access->listings($user, $area, 'inspections');
        $filters = $request->only(['q', 'listing', 'agent', 'source', 'band', 'min', 'max', 'from', 'to', 'followed', 'tag', 'sort', 'page', 'view']);
        $board = $area !== 'seller' && ($filters['view'] ?? null) === 'board'; // the buyer board shows every buyer (Sprint 50.5)
        $chosen = ($filters['listing'] ?? '') !== '' ? (clone $listings)->where('public_id', (string) $filters['listing'])->first() : null;
        $agency = app(CurrentAgency::class)->get();

        return Inertia::render('leads/buyer-leads', [
            'area' => $area,
            'filters' => $filters,
            'results' => $this->leads->search($listings, $area, $board ? [...$filters, 'all' => true] : $filters),
            'buyerStages' => BuyerStages::STAGES,
            'listings' => (clone $listings)->orderByDesc('id')->limit(300)->get()->map(fn (Listing $l) => ['id' => $l->public_id, 'address' => $l->displayAddress()])->values(),
            'agents' => $area === 'agency' && $agency !== null ? $agency->members()->orderBy('name')->get(['users.id', 'users.name'])->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values() : [],
            'sources' => BuyerLeads::SOURCES,
            'tags' => AttendeeNotes::TAGS,
            'chosen' => $chosen !== null ? ['id' => $chosen->public_id, 'address' => $chosen->displayAddress(), 'agency' => $chosen->agency_id !== null,
                'seller_names' => $chosen->show_buyer_names_to_seller] : null,
        ]);
    }

    /** Move a buyer on the board (Sprint 50.5). Only for homes this person can see. */
    public function stage(Request $request, int $enquiry): RedirectResponse
    {
        abort_if($this->area($request) === 'seller', 404);
        $data = $request->validate(['stage' => ['required', Rule::in(array_keys(BuyerStages::STAGES))]]);
        $listingIds = $this->access->listings($this->authUser($request), $this->area($request), 'inspections')->pluck('id');
        $model = Enquiry::acrossAgencies()->whereIn('listing_id', $listingIds)->findOrFail($enquiry);
        app(BuyerStages::class)->move($model, (string) $data['stage'], $this->authUser($request));

        return back()->with('status', ($model->name ?? 'The buyer').' moved to '.BuyerStages::STAGES[$data['stage']].'.');
    }

    /** The vendor's one-page report: no email or phone, names only when allowed. */
    public function pdf(Request $request, string $listing): HttpResponse
    {
        $model = $this->listing($request, $listing);
        $this->audit->log('buyer_leads.report_pdf', $model, [], [], $this->authUser($request));

        return response($this->leads->pdf($model), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($model->displayAddress()).'-buyer-report.pdf"']);
    }

    /** Every buyer with contact details, for the agency's own use. Each download is audited. */
    public function csv(Request $request, string $listing): HttpResponse
    {
        $model = $this->listing($request, $listing);
        $this->audit->log('buyer_leads.csv', $model, [], [], $this->authUser($request));

        return response($this->leads->csv($model), 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($model->displayAddress()).'-buyers.csv"']);
    }

    /** Whether the seller sees buyers' names (never their email or phone). Off by default. */
    public function sellerNames(Request $request, string $listing): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        abort_if($model->agency_id === null, 404);
        $data = $request->validate(['show' => ['required', 'boolean']]);
        $model->forceFill(['show_buyer_names_to_seller' => (bool) $data['show']])->save();
        $this->audit->log('listing.seller_names', $model, [], ['show' => (bool) $data['show']], $this->authUser($request));

        return back()->with('status', $data['show'] ? 'The seller now sees buyers’ names. Never their email or phone.' : 'The seller no longer sees buyers’ names.');
    }

    private function listing(Request $request, string $listing): Listing
    {
        return $this->access->listings($this->authUser($request), $this->area($request), 'inspections')->where('public_id', $listing)->firstOrFail();
    }

    private function area(Request $request): string
    {
        $area = (string) $request->route('area');
        abort_unless(in_array($area, ['seller', 'agent', 'agency'], true), 404);

        return $area;
    }
}
