<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Buyer\Models\SavedHome;
use App\Domain\Dashboard\ListingViews;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Feeds\ExchangeRates;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\MobileVerification;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Listing\Public\MainSiteListings;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Studio\ListingSchema;
use App\Domain\Listing\Translations\ListingTranslations;
use App\Domain\Marketing\Analytics\Funnel;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Marketing\Templates\MarketingAssets;
use App\Domain\Newsletter\Engagement;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public listing pages and search on a storefront, and buyer enquiries from them.
 */
class PropertyController extends Controller
{
    public function __construct(private readonly PublicListings $listings, private readonly CurrentStorefront $current) {}

    public function index(Request $request, Seo $seo): Response
    {
        $storefront = $this->storefront();
        $filters = $request->validate([
            'type' => ['nullable', 'in:buy,rent'],
            'suburb' => ['nullable', 'string', 'max:60'],
            'min' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'max' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'beds' => ['nullable', 'integer', 'min:0', 'max:10'],
            'property_type' => ['nullable', 'string', 'max:40'],
            'sold' => ['nullable', 'boolean'],
        ]);
        $filters['sold'] = $request->boolean('sold');
        $page = $this->listings->search($storefront, $filters);

        $rent = ($filters['type'] ?? null) === 'rent';
        $title = $filters['sold'] ? 'Recently sold' : ($rent ? 'Homes for rent' : 'Properties for sale');
        $filtered = collect($filters)->except(['type'])->filter(fn ($v) => $v !== null && $v !== false && $v !== '')->isNotEmpty();
        $seo->set([
            'title' => $title,
            'description' => "{$title} with {$storefront->name}. Private sales listed by their owners, with photos, floor plans and prices.",
            'indexable' => ! $filtered && $request->integer('page', 1) === 1,
            'canonical' => '/properties'.($rent ? '?type=rent' : ''),
        ]);

        return Inertia::render('storefront/properties', [
            'title' => $title,
            'filters' => [...$filters, 'type' => $rent ? 'rent' : 'buy'],
            'results' => [
                'data' => array_map(fn (Listing $l) => $this->listings->card($l), array_values($page->items())),
                'total' => $page->total(),
                'current' => $page->currentPage(),
                'last' => $page->lastPage(),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
            ],
            'propertyTypes' => ListingSchema::TYPES['residential'],
        ])->toResponse($request);
    }

    public function show(Request $request, string $slug, Seo $seo, Funnel $funnel, MarketingAssets $assets): Response|RedirectResponse
    {
        $storefront = $this->storefront();
        $listing = $this->listings->find($storefront, $slug);
        abort_if($listing === null, 404);

        if (in_array($listing->status, PublicListings::GONE, true)) {
            $seo->set(['title' => 'No longer available', 'indexable' => false]);

            return Inertia::render('storefront/property-gone', ['suburb' => $listing->suburb_name, 'searchUrl' => '/properties?suburb='.urlencode($listing->suburb_name)])
                ->toResponse($request)->setStatusCode(410);
        }
        abort_unless(in_array($listing->status, PublicListings::VISIBLE, true), 404);
        if ($listing->agency_id !== null) {
            app(Engagement::class)->viewed($request, $listing->agency_id, $listing->id); // a known contact looked at this home (Sprint 33.5)
        }

        $path = $this->listings->path($listing);
        if ('/property/'.$slug !== $path) {
            return redirect($path, 301); // the suburb changed, or an old address was used
        }

        app(ListingViews::class)->record($request, $listing);
        // Arrived from the Soldly main site's search (Sprint 29.1): an enquiry says so.
        if ($request->query('from') === MainSiteListings::FROM && $request->hasSession()) {
            $request->session()->put('main_site.'.$listing->public_id, true);
        }
        $page = $this->listings->page($listing);
        // Link previews use the branded social image when it has been made, else the cover photo.
        $image = $assets->sharePath($listing) !== null
            ? $seo->url("/listing-share/{$listing->public_id}.jpg")
            : (isset($page['photos'][0]) ? $seo->url($page['photos'][0]['src']) : null);
        $seo->set([
            'title' => ($listing->headline ?? $this->listings->typeLabel($listing)).', '.$listing->displayAddress(),
            'description' => Str::limit(trim($this->listings->typeLabel($listing).' in '.$listing->suburb_name.'. '.$this->listings->price($listing).'. '.Str::squish((string) $listing->description)), 300),
            'indexable' => true,
            'canonical' => $this->canonical($path, $listing),
            'modified' => ($listing->updated_at ?? now())->toIso8601String(),
            'image' => $image,
        ])->addSchema($this->listings->schema($listing, $seo->url($path), $image))
            ->addBreadcrumbs([
                ['name' => 'Properties', 'path' => '/properties'],
                ['name' => $listing->displayAddress(), 'path' => $path],
            ]);
        $funnel->record($request, 'listing_view');

        $user = $request->user();

        return Inertia::render('storefront/property', [
            'listing' => $page,
            // Saved homes (Sprint 9.2): null for guests, who sign in first.
            'saved' => $user instanceof User ? SavedHome::query()->where('user_id', $user->id)->where('listing_id', $listing->id)->exists() : null,
            // Overseas buyers (Sprint 18.5): approved translations, and the price in their currency.
            'translations' => app(ListingTranslations::class)->approved($listing),
            'languages' => ListingTranslations::LOCALES,
            'lang' => is_string($request->query('lang')) && array_key_exists($request->query('lang'), ListingTranslations::LOCALES) ? $request->query('lang') : null,
            'money' => $listing->listing_type !== ListingType::Rental && $listing->show_price && $listing->price_mode !== 'hidden' && $listing->price_min !== null
                ? ['aud' => (int) ($listing->currency === 'AUD' ? $listing->price_min : 0), 'currency' => $listing->currency, 'rates' => app(ExchangeRates::class)->all(), 'foreign_buyers' => $listing->new_dwelling || $listing->category === PropertyCategory::Land]
                : null,
        ])->toResponse($request);
    }

    /**
     * Every photo and floor plan at full size on one page, opened in a new tab from the listing (Sprint 68.1).
     */
    public function photos(Request $request, string $slug, Seo $seo): Response|RedirectResponse
    {
        $listing = $this->listings->find($this->storefront(), $slug);
        abort_unless($listing !== null && in_array($listing->status, PublicListings::VISIBLE, true), 404);

        $path = $this->listings->path($listing);
        if ('/property/'.$slug !== $path) {
            return redirect($path.'/photos', 301);
        }

        $page = $this->listings->page($listing);
        $seo->set([
            'title' => 'Photos: '.$listing->displayAddress(),
            'indexable' => false, // the listing page is the one search engines see
        ]);

        return Inertia::render('storefront/property-photos', [
            'address' => $page['address'],
            'listingUrl' => $path,
            'photos' => $page['photos'],
            'floorPlans' => $page['floor_plans'],
        ])->toResponse($request);
    }

    public function enquire(Request $request, string $slug, ListingEnquiries $enquiries): RedirectResponse
    {
        $listing = $this->listings->find($this->storefront(), $slug);
        abort_if($listing === null || ! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/'],
            'message' => ['nullable', 'string', 'max:2000'],
            'documents' => ['boolean'],
            'website' => ['nullable', 'max:0'], // honeypot: people never fill it in
        ], ['phone.regex' => 'Enter a phone number, or leave it empty.', 'website.max' => 'Something went wrong. Please try again.']);

        $fromMainSite = $request->hasSession() && $request->session()->get('main_site.'.$listing->public_id) === true;
        $enquiries->receive($listing, [
            'name' => (string) $data['name'],
            'email' => (string) $data['email'],
            'phone' => isset($data['phone']) ? (string) $data['phone'] : null,
            'message' => isset($data['message']) ? (string) $data['message'] : null,
            'documents' => (bool) ($data['documents'] ?? false),
        ], $fromMainSite ? EnquirySource::SoldSolo : EnquirySource::Storefront, null, $fromMainSite ? 'Main site search' : null);

        return back()->with('status', 'Thanks, your enquiry has been sent. You will hear back by email.');
    }

    /** Book a place at an open home from the listing page. */
    public function book(Request $request, string $slug, int $inspection, Inspections $inspections): RedirectResponse
    {
        $listing = $this->bookable($slug);
        $model = Inspection::query()->where('listing_id', $listing->id)->findOrFail($inspection);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/'],
            'people' => ['nullable', 'integer', 'min:1', 'max:6'],
            'website' => ['nullable', 'max:0'],
        ], ['phone.regex' => 'Enter a phone number, or leave it empty.']);
        $inspections->book($model, ['name' => (string) $data['name'], 'email' => (string) $data['email'], 'phone' => $data['phone'] ?? null, 'people' => (int) ($data['people'] ?? 1)]);

        return back()->with('status', 'Booked. We have emailed you the details and a calendar invitation.');
    }

    /** A code to the buyer's mobile before asking for a private inspection. */
    public function inspectionCode(Request $request, string $slug, MobileVerification $verification): RedirectResponse
    {
        $this->bookable($slug);
        $data = $request->validate(['phone' => ['required', 'string', 'max:32'], 'email' => ['nullable', 'email', 'max:190']]);
        $via = $verification->send((string) $data['phone'], $data['email'] ?? null);

        return back()->with('inspection_code_sent', $via);
    }

    public function requestInspection(Request $request, string $slug, MobileVerification $verification, Inspections $inspections): RedirectResponse
    {
        $listing = $this->bookable($slug);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['required', 'string', 'max:32'],
            'code' => ['required', 'digits:6'],
            'preferred_times' => ['required', 'string', 'max:500'],
        ]);
        if (! $verification->check((string) $data['phone'], (string) $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }
        $inspections->requestPrivate($listing, ['name' => (string) $data['name'], 'email' => (string) $data['email'], 'phone' => (string) $data['phone'], 'preferred_times' => (string) $data['preferred_times']]);

        return back()->with('status', 'Request sent. You will hear back with a time.');
    }

    private function bookable(string $slug): Listing
    {
        $listing = $this->listings->find($this->storefront(), $slug);
        abort_if($listing === null || ! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true), 404);

        return $listing;
    }

    private function storefront(): Storefront
    {
        $storefront = $this->current->get();
        abort_if($storefront === null, 404);

        return $storefront;
    }

    /** The listing's main address: this page, or the agency's own website when it chose that (Sprint 13.4). */
    private function canonical(string $path, Listing $listing): string
    {
        $site = $this->storefront();
        $template = $site->website_listing_url;

        return $site->main_site === 'website' && is_string($template) && str_starts_with($template, 'https://') && str_contains($template, '{id}')
            ? str_replace('{id}', strtolower($listing->public_id), $template)
            : $path;
    }
}
