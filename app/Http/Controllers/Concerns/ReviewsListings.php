<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Review\ListingApprovals;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\ReviewStatus;
use App\Domain\Listing\Score\ListingScore;
use App\Domain\Listing\Studio\ListingStudio;
use App\Domain\Seller\Portals\PortalExtras;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\PortalStatus;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The approval queue screens, shared by the agency back office (its own storefront) and the
 * super admin (SoldSolo's storefront). The using controller scopes the reviews.
 */
trait ReviewsListings
{
    /**
     * @return Builder<ListingReview>
     */
    abstract protected function reviews(): Builder;

    abstract protected function area(): string;

    abstract protected function agencyId(): ?int;

    public function index(): Response
    {
        $pending = $this->reviews()->pending()->with(['listing.seller', 'listing.package'])->orderBy('due_at')->get();
        $recent = $this->reviews()->whereIn('status', [ReviewStatus::Approved, ReviewStatus::ChangesRequested])->with(['listing', 'reviewer'])->latest('reviewed_at')->limit(15)->get();
        $agencyId = $this->agencyId();

        return Inertia::render('areas/agency/approvals', [
            'area' => $this->area(),
            'base' => '/'.$this->area().'/approvals',
            'pending' => $pending->map(fn (ListingReview $r) => [
                'id' => $r->id,
                'submitted_at' => $r->submitted_at->toIso8601String(),
                'due_at' => $r->due_at->toIso8601String(),
                'overdue' => $r->isOverdue(),
                'checks' => $r->checks ?? [],
                'compliance' => [
                    'blocking' => app(ComplianceChecklist::class)->blocking($r->listing, 'live'),
                    'can_override' => app(ComplianceChecklist::class)->canOverride($r->listing, $this->reviewer(request())),
                ],
                'listing' => [
                    'id' => $r->listing->public_id,
                    'address' => $r->listing->displayAddress(),
                    'property_type' => $r->listing->property_type,
                    'bedrooms' => $r->listing->bedrooms,
                    'bathrooms' => $r->listing->bathrooms,
                    'headline' => $r->listing->headline,
                    'description' => $r->listing->description,
                    'price_display' => $r->listing->price_display,
                    'photos' => $r->listing->media()->where('type', MediaType::Photo->value)->count(),
                    'package' => $r->listing->package?->name,
                    'seller' => $r->listing->seller?->name,
                    'seller_email' => $r->listing->seller?->email,
                    // The agency's own listing: the agent who leads it (Sprint 48.25).
                    'agency_led' => $r->listing->seller_id === null && $r->listing->agency_id !== null,
                    'agent' => $r->listing->leadAgent?->name,
                    'agent_email' => $r->listing->leadAgent?->email,
                    'ai' => ListingStudio::assisted($r->listing),
                    'score' => app(ListingScore::class)->refresh($r->listing),
                    'portal_defaults' => array_map(fn (Portal $p) => $p->key, app(PortalStatus::class)->defaults($r->listing)),
                    // Sprint 71.3: a private seller's included portals and the extras they chose, with the price shown.
                    'private_portals' => app(PortalExtras::class)->applies($r->listing) ? [
                        'included' => array_map(fn (Portal $p) => $p->key, app(PortalExtras::class)->included($r->listing)),
                        'extras' => $r->extra_portals ?? [],
                    ] : null,
                ],
                // Sprint 51.1: who approves it and why, and the buyer page exactly as it will look.
                'approver' => $this->approver($r),
                'preview_url' => '/'.$this->area().'/listings/'.$r->listing->public_id.'/preview?frame=1',
            ])->values(),
            'recent' => $recent->map(fn (ListingReview $r) => [
                'id' => $r->id,
                'address' => $r->listing->displayAddress(),
                'status' => $r->status->value,
                'status_label' => $r->status->label(),
                'reason' => $r->reason,
                'reviewer' => $r->reviewer?->name,
                'reviewed_at' => $r->reviewed_at?->toIso8601String(),
            ])->values(),
            'agents' => $agencyId === null ? [] : AgencyMembership::query()->where('agency_id', $agencyId)->where('status', MembershipStatus::Active->value)->with('user')->get()
                ->map(fn (AgencyMembership $m) => ['id' => $m->user_id, 'name' => (string) $m->user?->name])->values(),
            'portals' => Portal::query()->where('is_active', true)->orderBy('sort_order')->get()->map(fn (Portal $p) => ['key' => $p->key, 'name' => $p->name])->values(),
        ]);
    }

    public function approve(Request $request, int $review, ListingApprovals $approvals): RedirectResponse
    {
        $model = $this->reviews()->findOrFail($review);
        $data = $request->validate([
            'headline' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:10000'],
            'price_display' => ['nullable', 'string', 'max:80'],
            'contact_agent_id' => ['nullable', 'integer'],
            'portals' => ['array'],
            'portals.*' => ['string', 'exists:portals,key'],
            'compliance_override' => ['nullable', 'string', 'max:500'],
            'extra_prices' => ['array'],
            'extra_prices.*' => ['nullable', 'integer', 'min:0', 'max:10000000'],
        ]);

        $approvals->approve(
            $model,
            $this->reviewer($request),
            ['headline' => $data['headline'] ?? null, 'description' => $data['description'] ?? null, 'price_display' => $data['price_display'] ?? null],
            isset($data['contact_agent_id']) ? (int) $data['contact_agent_id'] : null,
            array_values($data['portals'] ?? []),
            $data['compliance_override'] ?? null,
            (array) ($data['extra_prices'] ?? []),
        );

        return back()->with('status', 'listing-approved');
    }

    public function sendBack(Request $request, int $review, ListingApprovals $approvals): RedirectResponse
    {
        $model = $this->reviews()->findOrFail($review);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:2000']], [
            'reason.required' => 'Tell the seller what to change.',
            'reason.min' => 'Tell the seller what to change, in a sentence or two.',
        ]);
        $approvals->sendBack($model, $this->reviewer($request), $data['reason']);

        return back()->with('status', 'listing-sent-back');
    }

    /** Who approves this listing, and why (Sprint 51.1). */
    private function approver(ListingReview $review): string
    {
        $listing = $review->listing;
        if ($review->agency_id === null) {
            return Brand::name().' approves this: the seller bought '.($listing->package !== null ? 'the '.$listing->package->name.' package' : 'a package').' on '.Brand::domain().'.';
        }
        $agency = (string) Agency::query()->whereKey($review->agency_id)->value('name');
        if ($listing->seller_id === null) {
            return "{$agency} approves this: ".($listing->leadAgent !== null ? $listing->leadAgent->name : 'an agent').' listed it for the agency.';
        }

        return "{$agency} approves this: the seller bought ".($listing->package !== null ? 'the '.$listing->package->name.' package' : 'a package')." on {$agency}’s website.";
    }

    private function reviewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
