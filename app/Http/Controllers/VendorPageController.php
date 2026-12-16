<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Brand\BrandKits;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\InspectionSlots;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Notifications\SellerChangedTimes;
use App\Domain\Leads\BuyerLeads;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\Models\SellerReport;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Vault;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The vendor's live page (Sprint 11.5), from their private link: every weekly report, inspections
 * and feedback, the offers summary (with the Sprint 7 offers page), and documents shared with them.
 * No account needed.
 */
class VendorPageController extends Controller
{
    public function show(string $token, AuditLogger $audit): Response
    {
        $listing = $this->listing($token);
        $listing->load(['agency.storefront', 'leadAgent']);
        $brand = app(BrandKits::class)->forListing($listing);
        $tz = (string) config('sale.timezones.'.strtoupper((string) $listing->state), 'Australia/Sydney');
        $profile = $listing->lead_agent_id !== null ? AgentProfile::acrossAgencies()->where('agency_id', $listing->agency_id)->where('user_id', $listing->lead_agent_id)->first() : null;
        $attendances = InspectionAttendance::query()->where('listing_id', $listing->id)->get();
        $audit->log('vendor_page.viewed', $listing);

        return Inertia::render('vendor/show', [
            'token' => $token,
            'listing' => ['address' => $listing->displayAddress(), 'status' => $listing->status->label(), 'price' => $listing->price_display,
                'days' => $listing->listed_at !== null ? (int) $listing->listed_at->diffInDays(now()) : null],
            'agency' => ['name' => $listing->agency->name ?? '', 'logo' => $brand->logoUrl(), 'brand' => $brand->toArray()],
            'agent' => $listing->leadAgent !== null ? ['name' => $listing->leadAgent->name, 'email' => $listing->leadAgent->email, 'phone' => $profile->phone ?? $listing->leadAgent->phone] : null,
            'reports' => SellerReport::query()->where('listing_id', $listing->id)->whereNotNull('sent_at')->latest('week_starting')->limit(52)->get()->map(fn (SellerReport $r) => $r->toDisplay())->values(),
            'inspections' => [
                'next' => Inspection::query()->where('listing_id', $listing->id)->upcoming()->orderBy('starts_at')->limit(3)->get()->map(fn (Inspection $i) => InspectionTimes::label($i))->values(),
                'people' => $attendances->count(),
                'interest' => ['hot' => $attendances->where('interest', 'hot')->count(), 'warm' => $attendances->where('interest', 'warm')->count(), 'cold' => $attendances->where('interest', 'cold')->count()],
                'feedback' => $attendances->whereNotNull('feedback')->sortByDesc('feedback_at')->take(10)->pluck('feedback')->values(),
            ],
            'offers' => ['count' => Offer::query()->visible()->where('listing_id', $listing->id)->count(), 'url' => url('/vendor-offers/'.$token)],
            // Sprint 47.1: the seller adds and cancels times when the agency allows it. No buyer names here.
            'times' => $this->times($listing),
            // Sprint 47.4: buyers' names only when the agency allows it; never email or phone.
            'buyers' => $listing->show_buyer_names_to_seller ? $attendances->load('contact')->groupBy('contact_id')
                ->map(fn ($g) => ['name' => $g->first()?->contact?->displayName() ?? 'Buyer', 'visits' => $g->count()])->values()->take(100) : null,
            'reportUrl' => url('/vendor/'.$token.'/report.pdf'),
            'documents' => $this->documents($listing)->map(fn (Document $d) => ['id' => $d->id, 'title' => $d->title, 'added' => $d->created_at->setTimezone($tz)->format('j M Y')])->values(),
        ]);
    }

    /** The vendor's buyer report as a PDF (Sprint 47.4): no contact details, names only if allowed. */
    public function report(string $token, BuyerLeads $leads, AuditLogger $audit): HttpResponse
    {
        $listing = $this->listing($token);
        $audit->log('vendor_page.report_pdf', $listing);

        return response($leads->pdf($listing), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="buyer-report.pdf"']);
    }

    /** Add an open home or private times from the vendor's page (Sprint 47.1). */
    public function addTimes(Request $request, string $token, InspectionSlots $slots, Inspections $inspections): RedirectResponse
    {
        $listing = $this->listing($token);
        $host = $this->host($listing, $slots);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['open_home', 'private_slots'])],
            'date' => ['required', 'date_format:Y-m-d'], 'start' => ['required', 'date_format:H:i'], 'end' => ['required', 'date_format:H:i'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'minutes' => ['nullable', 'integer', Rule::in(InspectionSlots::LENGTHS)], 'gap' => ['nullable', 'integer', Rule::in(InspectionSlots::GAPS)],
        ]);
        $zone = InspectionTimes::zone($listing);
        $from = Carbon::parse("{$data['date']} {$data['start']}", $zone)->utc();
        $to = Carbon::parse("{$data['date']} {$data['end']}", $zone)->utc();
        if ($data['kind'] === 'private_slots') {
            $n = count($slots->offer($listing, $from, $to, (int) ($data['minutes'] ?? 30), (int) ($data['gap'] ?? 0), $host, true));
            $what = "offered {$n} private inspection times on ".$from->copy()->setTimezone($zone)->format('D j M');
        } else {
            $i = $inspections->schedule($listing, ['starts_at' => $from, 'ends_at' => $to, 'capacity' => $data['capacity'] ?? null], $host, true);
            $what = 'added an open home: '.InspectionTimes::label($i);
        }
        $this->tellAgent($listing, $host, $what);

        return back()->with('status', 'Added. It shows on the listing page, and your agent has been told.');
    }

    /** Cancel a time from the vendor's page; anyone booked is told (Sprint 47.1). */
    public function cancelTime(string $token, int $inspection, InspectionSlots $slots, Inspections $inspections): RedirectResponse
    {
        $listing = $this->listing($token);
        $host = $this->host($listing, $slots);
        $model = Inspection::query()->where('listing_id', $listing->id)->whereNull('cancelled_at')->where('starts_at', '>', now())->findOrFail($inspection);
        $inspections->cancel($model, $host);
        $this->tellAgent($listing, $host, 'cancelled the inspection on '.InspectionTimes::label($model));

        return back()->with('status', 'Cancelled. Anyone booked has been told, and so has your agent.');
    }

    /** The agent the times belong to; the seller can only act when the agency allows it. */
    private function host(Listing $listing, InspectionSlots $slots): User
    {
        abort_unless($slots->sellerManages($listing), 403);
        $host = $listing->lead_agent_id !== null ? User::query()->find($listing->lead_agent_id) : null;
        if ($host === null) {
            throw ValidationException::withMessages(['date' => 'Your agency needs to choose an agent for your home first. Please ask them.']);
        }

        return $host;
    }

    private function tellAgent(Listing $listing, User $agent, string $what): void
    {
        app(AuditLogger::class)->log('vendor_page.inspection_times', $listing, [], ['what' => $what]);
        $agent->notify(new SellerChangedTimes($listing, $what, url('/agent/inspections')));
    }

    /** @return array{can_manage: bool, upcoming: array<int, array<string, mixed>>, lengths: list<int>, gaps: list<int>} */
    private function times(Listing $listing): array
    {
        $slots = app(InspectionSlots::class);

        return [
            'can_manage' => $slots->sellerManages($listing) && $listing->lead_agent_id !== null,
            'upcoming' => Inspection::query()->where('listing_id', $listing->id)->upcoming()->orderBy('starts_at')->limit(40)->get()
                ->map(fn (Inspection $i) => ['id' => $i->id, 'label' => InspectionTimes::label($i), 'type' => $i->type->value, 'bookable' => $i->bookable,
                    'booked' => $i->bookings()->whereIn('status', ['booked', 'attended'])->count()])->values()->all(),
            'lengths' => InspectionSlots::LENGTHS,
            'gaps' => InspectionSlots::GAPS,
        ];
    }

    public function document(string $token, int $document, Vault $vault, AuditLogger $audit): HttpResponse
    {
        $listing = $this->listing($token);
        $doc = $this->documents($listing)->firstWhere('id', $document);
        abort_if($doc === null || $doc->current === null, 404);
        $audit->log('vendor_page.document', $listing, [], ['document' => $doc->id]);

        return response($vault->read($doc->current), 200, ['Content-Type' => $doc->current->mime, 'Content-Disposition' => 'attachment; filename="'.addslashes($doc->current->original_name).'"']);
    }

    /**
     * Shared with the vendor: documents shared with buyers or on request, and the listing authority.
     *
     * @return Collection<int, Document>
     */
    private function documents(Listing $listing): Collection
    {
        return Document::query()->with('current')->where('listing_id', $listing->id)
            ->where(fn ($q) => $q->whereIn('sharing', ['buyers', 'on_request'])->orWhere('title', 'Listing authority'))->latest('id')->get();
    }

    private function listing(string $token): Listing
    {
        $listingId = ListingOfferSettings::query()->where('vendor_token', $token)->value('listing_id');
        abort_if($listingId === null, 404);

        return Listing::acrossAgencies()->whereNotNull('agency_id')->whereKey((int) $listingId)->firstOrFail();
    }
}
