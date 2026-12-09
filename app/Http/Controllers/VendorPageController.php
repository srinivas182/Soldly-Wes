<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Brand\BrandKits;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\Models\SellerReport;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Vault;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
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
            'documents' => $this->documents($listing)->map(fn (Document $d) => ['id' => $d->id, 'title' => $d->title, 'added' => $d->created_at->setTimezone($tz)->format('j M Y')])->values(),
        ]);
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
