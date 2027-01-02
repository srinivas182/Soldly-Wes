<?php

namespace App\Domain\Listing\Public;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Ai\AiClient;
use App\Domain\Assistant\BuyerAssistant;
use App\Domain\Contact\Phone;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\PlaceQuery;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Media\MediaLibrary;
use App\Domain\Listing\Media\PhotoCoach;
use App\Domain\Listing\Media\TourLinks;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Reels\ListingReels;
use App\Domain\Listing\Studio\ListingSchema;
use App\Domain\Listing\Studio\PriceRules;
use App\Domain\Marketing\Seo\SuburbPages;
use App\Domain\Offer\Offers;
use App\Domain\Sale\Results\SaleResults;
use App\Domain\Storefront\Branding\Colours;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Vault\Models\Document;
use App\Domain\Voice\Models\ListingPhoneLine;
use App\Support\Brand;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Listings as buyers see them on a storefront: which listings each storefront shows, their
 * addresses (URLs never include a street number), the page and card data, search and the
 * structured data for search engines and AI answers.
 */
class PublicListings
{
    /** Statuses with a public page. Withdrawn and off-market listings answer "no longer available". */
    public const VISIBLE = [ListingStatus::Active, ListingStatus::UnderOffer, ListingStatus::Sold, ListingStatus::Leased];

    public const GONE = [ListingStatus::Withdrawn, ListingStatus::OffMarket, ListingStatus::Archived];

    /** Photo sizes served publicly, by name, with the width used in srcset. */
    public const SIZES = ['thumb' => 400, 'medium' => 800, 'large' => 1600];

    /**
     * Listings that belong to this storefront: an agency's own listings, or private sales on
     * SoldSolo's own storefront.
     *
     * @return Builder<Listing>
     */
    public function owned(Storefront $storefront): Builder
    {
        $query = Listing::acrossAgencies();

        return $storefront->is_house || $storefront->agency_id === null
            ? $query->whereNull('agency_id')
            : $query->where('agency_id', $storefront->agency_id);
    }

    /** The page address: suburb, state, postcode and the listing id. Never a street number. */
    public function path(Listing $listing): string
    {
        return '/property/'.Str::slug("{$listing->suburb_name} {$listing->state} {$listing->postcode}").'-'.Str::lower($listing->public_id);
    }

    /**
     * The website design the listing page uses (Sprint 51.4): the look of the agency's site (SoldSolo's for
     * private listings) and its brand colour, the same on the site, in previews and in approvals.
     *
     * @return array{look: string|null, primary: string|null}
     */
    public function design(Listing $listing): array
    {
        $storefront = $listing->agency_id !== null
            ? Storefront::query()->where('agency_id', $listing->agency_id)->first()
            : Storefront::query()->where('is_house', true)->first();

        return ['look' => $storefront?->look(), 'primary' => $storefront !== null ? Colours::accessible($storefront->primary_color) : null];
    }

    /** The full page address on the storefront that shows the listing. */
    public function absoluteUrl(Listing $listing): string
    {
        $storefront = $listing->agency_id !== null
            ? Storefront::query()->where('agency_id', $listing->agency_id)->first()
            : Storefront::query()->where('is_house', true)->first();

        return $storefront !== null ? $storefront->url($this->path($listing)) : url($this->path($listing));
    }

    /** Find a listing from its page address on this storefront (any status; callers decide). */
    public function find(Storefront $storefront, string $slug): ?Listing
    {
        $id = Str::lower(Str::afterLast($slug, '-'));
        if (strlen($id) !== 26) {
            return null;
        }

        return $this->owned($storefront)->where('public_id', $id)->first();
    }

    /** Public photo address (stable, cacheable; only served while the listing is public). */
    public function photoUrl(Listing $listing, ListingMedia $media, string $size): string
    {
        return "/listing-photos/{$listing->public_id}/{$media->id}/{$size}.jpg";
    }

    public function price(Listing $listing): string
    {
        if ($listing->listing_type === ListingType::Rental) {
            return $listing->rent_per_week !== null ? '$'.number_format($listing->rent_per_week).' per week' : 'Contact for rent';
        }
        if ($listing->status === ListingStatus::Sold) {
            return $listing->sold_price_disclosed && $listing->sold_price !== null ? 'Sold for $'.number_format($listing->sold_price) : 'Sold';
        }

        return PriceRules::display($listing) ?? $listing->price_display ?? PriceRules::contact($listing);
    }

    /**
     * What a listing card shows in search and on the storefront home.
     *
     * @return array<string, mixed>
     */
    public function card(Listing $listing): array
    {
        /** @var ListingMedia|null $cover */
        $cover = $listing->photos->sortBy('position')->first();

        return [
            'id' => $listing->public_id,
            'url' => $this->path($listing),
            'address' => $listing->displayAddress(),
            'suburb' => $listing->suburb_name,
            'headline' => $listing->headline,
            'price' => $this->price($listing),
            'status' => $listing->status->value,
            'status_label' => $listing->status->label(),
            'type' => $this->typeLabel($listing),
            'beds' => $listing->bedrooms,
            'baths' => $listing->bathrooms,
            'cars' => $listing->car_spaces,
            'land' => $listing->land_area !== null ? $this->area((float) $listing->land_area, $listing->land_area_unit) : null,
            'photo' => $cover !== null && isset($cover->variant_paths['medium']) ? $this->photoUrl($listing, $cover, 'medium') : null,
            'photo_altered' => $cover !== null && $cover->is_digitally_altered,
        ];
    }

    /**
     * Everything the listing page shows.
     *
     * @return array<string, mixed>
     */
    public function page(Listing $listing): array
    {
        $media = $listing->media()->orderBy('position')->get();
        $photos = $media->where('type', MediaType::Photo)->filter(fn (ListingMedia $m) => isset($m->variant_paths['large']))->values();
        $plans = $media->where('type', MediaType::FloorPlan)->values();
        $features = [];
        $headings = (array) config('listing.feature_groups');
        $meanings = (array) config('listing.accessibility_meanings');
        foreach ((array) config('listing.features') as $group => $items) {
            foreach ((array) $items as $key => $label) {
                if (in_array($key, $listing->features ?? [], true)) {
                    // Sprint 71.1: socialrealestate.ai's headings, and what an accessibility item means.
                    $features[] = ['key' => (string) $key, 'label' => (string) $label, 'group' => (string) $group,
                        'group_label' => (string) ($headings[$group] ?? $group), 'meaning' => $meanings[$key] ?? null];
                }
            }
        }

        $video = $media->firstWhere('type', MediaType::Video);
        $tour = $media->firstWhere('type', MediaType::VirtualTour);

        return [
            ...$this->card($listing),
            'description' => $listing->description,
            'listing_type' => $listing->listing_type->value,
            'sale_method' => $listing->sale_method?->label(),
            'auction_at' => $listing->sale_method === SaleMethod::Auction ? $listing->auction_at?->toIso8601String() : null,
            'available_from' => $listing->available_from?->toDateString(),
            'bond' => $listing->bond,
            'building' => $listing->building_area !== null ? $this->area((float) $listing->building_area, $listing->building_area_unit) : null,
            'ensuites' => $listing->ensuites,
            'year_built' => $listing->year_built,
            'energy_rating' => $listing->energy_rating !== null ? (float) $listing->energy_rating : null,
            'features' => $features,
            'accessibility_details' => $listing->accessibility_details,
            'highlights' => $listing->highlights ?? [],
            'photos' => array_values($photos->map(fn (ListingMedia $m) => [
                'id' => $m->id,
                'src' => $this->photoUrl($listing, $m, 'large'),
                'srcset' => implode(', ', array_map(fn (string $size, int $w) => $this->photoUrl($listing, $m, $size)." {$w}w", array_keys(self::SIZES), self::SIZES)),
                'alt' => $m->caption ?? $this->photoAlt($listing, $m),
                'altered' => $m->is_digitally_altered,
            ])->all()),
            'floor_plans' => array_values($plans->map(fn (ListingMedia $m) => [
                'id' => $m->id,
                'src' => $m->mime_type === 'application/pdf' ? "/listing-photos/{$listing->public_id}/{$m->id}/file.pdf" : $this->photoUrl($listing, $m, 'large'),
                'pdf' => $m->mime_type === 'application/pdf',
            ])->all()),
            'video' => $video?->url !== null ? $this->embed($video->url) : null,
            'tour' => $tour?->url,
            // Sprint 16.4: iGUIDE and Matterport tours embedded; walkthrough videos with a cover; the reel.
            'tour_embed' => TourLinks::tour($tour?->url),
            'video_player' => $video?->url !== null ? TourLinks::video($video->url) : null,
            'reel' => app(ListingReels::class)->publicReel($listing),
            'track_record' => $this->trackRecord($listing),
            // The agent price guide (Sprint 67.1): the newest PDF, opened on the page.
            'price_guide_pdf' => ($guide = $media->where('type', MediaType::Document)->whereIn('doc_kind', MediaLibrary::PUBLIC_DOC_KINDS)
                ->where('mime_type', 'application/pdf')->sortByDesc('id')->first()) !== null
                ? ['url' => "/listing-photos/{$listing->public_id}/{$guide->id}/file.pdf", 'label' => MediaLibrary::DOC_KINDS['price_guide']]
                : null,
            'documents' => array_values($media->where('type', MediaType::Document)->where('visibility', 'on_request')->whereNotIn('doc_kind', MediaLibrary::PUBLIC_DOC_KINDS)
                ->map(fn (ListingMedia $m) => MediaLibrary::DOC_KINDS[$m->doc_kind ?? 'other'] ?? 'Document')->toBase()
                ->merge(Document::query()->where('listing_id', $listing->id)->whereIn('sharing', ['on_request', 'buyers'])->whereNotNull('current_version_id')->get()
                    ->map(fn (Document $d) => $d->kindLabel()))
                ->unique()->values()->all()),
            'map' => $listing->display_street_address && $listing->latitude !== null && $listing->longitude !== null
                ? 'https://www.openstreetmap.org/?mlat='.$listing->latitude.'&mlon='.$listing->longitude.'#map=17/'.$listing->latitude.'/'.$listing->longitude
                : null,
            'can_enquire' => in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true),
            'inspections' => in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true)
                ? array_values(Inspection::query()->with('listing')->where('listing_id', $listing->id)->where('type', InspectionType::OpenHome->value)->upcoming()->limit(6)->get()
                    // Sprint 47.1: free private times buyers can book, one buyer each; taken ones are not shown.
                    ->concat(Inspection::query()->with('listing')->where('listing_id', $listing->id)->where('bookable', true)->upcoming()->orderBy('starts_at')->limit(30)->get()
                        ->filter(fn (Inspection $i) => $i->placesLeft() !== 0)->take(12))
                    ->sortBy(fn (Inspection $i) => $i->starts_at->getTimestamp())
                    ->map(fn (Inspection $i) => ['id' => $i->id, 'label' => InspectionTimes::label($i), 'starts_at' => $i->starts_at->toIso8601String(), 'ends_at' => $i->ends_at->toIso8601String(), 'places_left' => $i->bookable ? null : $i->placesLeft(),
                        'registration_required' => $i->registration_required, 'running_late' => $i->running_late_minutes, 'private' => $i->bookable])->values()->all())
                : [],
            'private_seller' => $listing->seller_id !== null,
            'offers_open' => Offers::closedReason($listing) === null,
            'assistant' => BuyerAssistant::enabledFor($listing) && app(AiClient::class)->available(),
            'seller_phone' => null, // Sprint 71.5: a private seller's own mobile is never shown; buyers use the private number
            // The listing's AI phone line (Sprint 16.2): answers any time, and keeps the owner's number private.
            'phone_line' => ($line = ListingPhoneLine::query()->where('listing_id', $listing->id)->where('status', 'active')->first()) !== null
                ? ['number' => Phone::display($line->number), 'tel' => $line->number.($line->code !== null ? ',,,'.$line->code : ''), 'code' => $line->code,
                    // Sprint 71.10: a private seller's number puts the call through to the owner; texts only on a number of its own.
                    // Sprint 73.2: the shared number takes texts too, starting with the listing's code (filled in on the phone).
                    'private' => $line->mode === 'private', 'texts' => $line->mode === 'private',
                    'sms' => $line->number.($line->code !== null ? '?&body='.rawurlencode($line->code.' ') : '')] : null,
            'suburb_id' => $listing->suburb_id,
            'updated_at' => $listing->updated_at?->toIso8601String(),
            // Sprint 51.4: who is selling it, and similar homes, for a complete listing page.
            'contact' => $this->contact($listing),
            // Sprint 51.9: the map on the page, the suburb at a glance, and a price for the repayments guide.
            'geo' => $listing->display_street_address && $listing->latitude !== null && $listing->longitude !== null
                ? ['lat' => round((float) $listing->latitude, 6), 'lng' => round((float) $listing->longitude, 6)] : null,
            'snapshot' => $this->snapshot($listing),
            'state' => $listing->state,
            'price_guide' => $this->priceGuide($listing),
            'show_repayments' => $listing->show_repayments, // Sprint 68.1
            'photos_url' => $this->path($listing).'/photos', // the full-size photos page (Sprint 68.1)
            'similar' => $this->similar($listing),
            'design' => $this->design($listing), // Sprint 51.4
        ];
    }

    /**
     * The agent or private seller buyers deal with.
     *
     * @return array{kind: string, name: string, title: string|null, agency: string|null, photo: string|null, phone: string|null}|null
     */
    private function contact(Listing $listing): ?array
    {
        if ($listing->seller_id !== null) {
            return ['kind' => 'seller', 'name' => 'The owner', 'title' => 'Selling privately', 'agency' => null, 'photo' => null,
                'phone' => null]; // Sprint 71.5: never the seller's own mobile
        }
        $agent = $listing->leadAgent;
        if ($agent === null) {
            $agency = $listing->agency_id !== null ? Agency::query()->find($listing->agency_id) : null;

            return $agency !== null ? ['kind' => 'agency', 'name' => $agency->name, 'title' => null, 'agency' => null, 'photo' => null, 'phone' => null, 'agency_logo' => $this->agencyLogo($listing)] : null;
        }
        $profile = AgentProfile::acrossAgencies()->where('user_id', $agent->id)->where('agency_id', $listing->agency_id)->first();

        return ['kind' => 'agent', 'name' => (string) $agent->name, 'title' => $profile?->title, 'agency' => Agency::query()->whereKey($listing->agency_id)->value('name'),
            'photo' => $profile?->photo_path !== null ? Storage::disk('public')->url($profile->photo_path) : null, 'phone' => $profile?->phone,
            'agency_logo' => $this->agencyLogo($listing)]; // Sprint 51.9
    }

    /** The middle of the price guide, for the repayments guide (Sprint 51.9); homes for sale only. */
    private function priceGuide(Listing $listing): ?int
    {
        $low = $listing->price_min ?? $listing->price_max;
        $high = $listing->price_max ?? $listing->price_min;
        if ($listing->listing_type !== ListingType::Sale || $low === null || $high === null) {
            return null;
        }

        return (int) round(($low + $high) / 2);
    }

    /** The agency's logo, for the agent card (Sprint 51.9). */
    private function agencyLogo(Listing $listing): ?string
    {
        return $listing->agency_id !== null ? Storefront::query()->where('agency_id', $listing->agency_id)->first()?->logoUrl() : null;
    }

    /**
     * The suburb at a glance (Sprint 51.9): the median from published open data, homes for sale and sold here on the
     * site, and buyers looking. Null when there is nothing to show.
     *
     * @return array{suburb: string, median: array{price: int, type: string, sales: int|null, period: string, source: string}|null, for_sale: int, sold: list<array{street: string, price: int|null, date: string, beds: int|null}>, median_days: int|null, buyers: int, url: string|null}|null
     */
    private function snapshot(Listing $listing): ?array
    {
        $suburb = $listing->suburb_id !== null ? Suburb::query()->find($listing->suburb_id) : null;
        if ($suburb === null) {
            return null;
        }
        $pages = app(SuburbPages::class);
        $type = in_array(strtolower((string) $listing->property_type), ['unit', 'apartment', 'flat', 'townhouse'], true) ? 'unit' : 'house';
        $median = $pages->latestMedian($suburb, $type);
        $sold = Listing::acrossAgencies()->where('suburb_id', $suburb->id)->where('status', ListingStatus::Sold->value)->whereNotNull('sold_at')
            ->where('sold_at', '>=', now()->subYear())->latest('sold_at')->limit(12)->get();
        $days = $sold->filter(fn (Listing $l) => $l->listed_at !== null)->map(fn (Listing $l) => (int) $l->listed_at?->diffInDays($l->sold_at))->sort()->values();
        $forSale = Listing::acrossAgencies()->published()->where('suburb_id', $suburb->id)->where('listing_type', $listing->listing_type->value)->whereKeyNot($listing->id)->count();
        $buyers = $pages->buyersLooking($suburb);
        if ($median === null && $sold->isEmpty() && $forSale === 0 && $buyers === 0) {
            return null;
        }

        return [
            'suburb' => (string) $suburb->name,
            'median' => $median === null ? null : ['price' => $median->median_price, 'type' => $type === 'unit' ? 'units' : 'houses', 'sales' => $median->sales_count,
                'period' => $median->period_end->format('F Y'), 'source' => $median->source],
            'for_sale' => $forSale,
            'sold' => array_values($sold->take(3)->map(fn (Listing $l) => ['street' => $l->display_street_address ? trim((string) $l->street_name) : '', 'price' => $l->sold_price_disclosed ? $l->sold_price : null,
                'date' => $l->sold_at?->format('M Y') ?? '', 'beds' => $l->bedrooms])->all()),
            'median_days' => $days->count() >= 3 ? (int) $days[intdiv($days->count(), 2)] : null,
            'buyers' => $buyers,
            'url' => $pages->isIndexable($suburb) ? $pages->path($suburb) : null,
        ];
    }

    /**
     * Up to three other homes from the same seller side (the agency, or private sellers), nearby first.
     *
     * @return list<array<string, mixed>>
     */
    private function similar(Listing $listing): array
    {
        $base = Listing::acrossAgencies()->published()->with('photos')->whereKeyNot($listing->id)->where('listing_type', $listing->listing_type->value)
            ->when($listing->agency_id !== null, fn (Builder $q) => $q->where('agency_id', $listing->agency_id), fn (Builder $q) => $q->whereNull('agency_id'));
        $near = (clone $base)->where(fn (Builder $q) => $q->where('suburb_id', $listing->suburb_id)->orWhere('postcode', $listing->postcode))->latest('listed_at')->limit(3)->get();
        $more = $near->count() < 3 ? (clone $base)->whereNotIn('id', $near->modelKeys())->latest('listed_at')->limit(3 - $near->count())->get() : collect();

        return array_values($near->concat($more)->map(fn (Listing $l) => $this->card($l))->all());
    }

    /**
     * The seller's or agency's verified results, for the listing page (Sprint 17.2). Only once there's something to show.
     *
     * @return array{name: string, median_days: int|null, count: int, rating: float|null, reviews: int, ready: bool}|null
     */
    private function trackRecord(Listing $listing): ?array
    {
        $agency = $listing->agency_id !== null ? Agency::query()->find($listing->agency_id) : null;
        $r = app(SaleResults::class)->for($agency?->id);
        if (! $r['ready'] && $r['reviews'] === 0) {
            return null;
        }

        return ['name' => $agency->name ?? Brand::name(), 'median_days' => $r['ready'] ? $r['median_days'] : null, 'count' => $r['count'], 'rating' => $r['rating'], 'reviews' => $r['reviews'], 'ready' => $r['ready']];
    }

    /**
     * Storefront search.
     *
     * @param  array{type?: string|null, suburb?: string|null, min?: int|null, max?: int|null, beds?: int|null, property_type?: string|null, sold?: bool}  $filters
     * @return LengthAwarePaginator<int, Listing>
     */
    public function search(Storefront $storefront, array $filters): LengthAwarePaginator
    {
        $query = $this->owned($storefront)->with('photos');

        if ($filters['sold'] ?? false) {
            $query->whereIn('status', [ListingStatus::Sold->value, ListingStatus::Leased->value])->latest('sold_at');
        } else {
            $query->published()->latest('listed_at');
        }
        $this->applyFilters($query, $filters);

        return $query->paginate(12)->withQueryString();
    }

    /**
     * The buyer's filters: sale or rent, suburb or postcode, bedrooms, type and price or rent.
     * Shared by storefront search and the main site (Sprint 29.1).
     *
     * @param  Builder<Listing>  $query
     * @param  array<string, mixed>  $filters
     */
    public function applyFilters(Builder $query, array $filters): void
    {
        $type = ($filters['type'] ?? null) === 'rent' ? ListingType::Rental : ListingType::Sale;
        $query->where('listing_type', $type->value);

        if (($suburb = trim((string) ($filters['suburb'] ?? ''))) !== '') {
            // "Manly", "2095" or a picked "Manly NSW 2095" (Sprint 29.4).
            ['name' => $name, 'postcode' => $postcode] = PlaceQuery::parse($suburb);
            $like = PlaceQuery::like($name);
            if ($like !== null) {
                $query->whereRaw("lower(suburb_name) like ? escape '!'", [$like]);
            }
            if ($postcode !== null) {
                $query->where('postcode', $postcode);
            }
        }
        if (($beds = $filters['beds'] ?? null) !== null && $beds > 0) {
            $query->where('bedrooms', '>=', $beds);
        }
        if (($propertyType = $filters['property_type'] ?? null) !== null && $propertyType !== '') {
            $query->where('property_type', $propertyType);
        }
        $min = $filters['min'] ?? null;
        $max = $filters['max'] ?? null;
        if ($type === ListingType::Rental) {
            if ($min !== null) {
                $query->where('rent_per_week', '>=', $min);
            }
            if ($max !== null) {
                $query->where('rent_per_week', '<=', $max);
            }
        } else {
            $query->priceBetween($min, $max);
        }
    }

    /**
     * schema.org data for search engines and AI answers. Only what buyers can already see.
     *
     * @return array<string, mixed>
     */
    public function schema(Listing $listing, string $url, ?string $image): array
    {
        $place = array_filter([
            '@type' => ListingSchema::categoryFor($listing->property_type)->value === 'residential' ? 'SingleFamilyResidence' : 'Place',
            'name' => $listing->displayAddress(),
            'numberOfRooms' => $listing->bedrooms,
            'numberOfBathroomsTotal' => $listing->bathrooms,
            'floorSize' => $listing->building_area !== null ? ['@type' => 'QuantitativeValue', 'value' => (float) $listing->building_area, 'unitCode' => 'MTK'] : null,
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $listing->display_street_address ? Str::before($listing->displayAddress(), ',') : null,
                'addressLocality' => $listing->suburb_name,
                'addressRegion' => $listing->state,
                'postalCode' => $listing->postcode,
                'addressCountry' => 'AU',
            ], fn ($v) => $v !== null),
        ], fn ($v) => $v !== null);

        $offer = array_filter([
            '@type' => 'Offer',
            'priceCurrency' => 'AUD',
            'price' => $listing->listing_type === ListingType::Rental ? $listing->rent_per_week : ($listing->show_price && $listing->price_mode !== 'hidden' ? $listing->price_min : null),
            'availability' => match ($listing->status) {
                ListingStatus::Sold, ListingStatus::Leased => 'https://schema.org/SoldOut',
                ListingStatus::UnderOffer => 'https://schema.org/LimitedAvailability',
                default => 'https://schema.org/InStock',
            },
            'businessFunction' => $listing->listing_type === ListingType::Rental ? 'http://purl.org/goodrelations/v1#LeaseOut' : 'http://purl.org/goodrelations/v1#Sell',
        ], fn ($v) => $v !== null);

        return array_filter([
            '@type' => 'RealEstateListing',
            '@id' => $url.'#listing',
            'url' => $url,
            'name' => $listing->headline ?? $listing->displayAddress(),
            'description' => $listing->description !== null ? Str::limit(Str::squish($listing->description), 500) : null,
            'datePosted' => $listing->listed_at?->toIso8601String(),
            'image' => $image,
            'about' => $place,
            'offers' => $offer,
        ], fn ($v) => $v !== null);
    }

    public function typeLabel(Listing $listing): string
    {
        $category = ListingSchema::categoryFor($listing->property_type)->value;

        return (string) (ListingSchema::TYPES[$category][$listing->property_type] ?? Str::headline($listing->property_type));
    }

    private function area(float $value, ?string $unit): string
    {
        return match ($unit) {
            'hectare', 'ha' => rtrim(rtrim(number_format($value, 2), '0'), '.').' ha',
            'acre' => rtrim(rtrim(number_format($value, 2), '0'), '.').' acres',
            default => number_format($value).' m²',
        };
    }

    private function photoAlt(Listing $listing, ListingMedia $media): string
    {
        $room = $media->room !== null && $media->room !== 'other' ? PhotoCoach::ROOMS[$media->room] ?? '' : '';

        return trim(($room !== '' ? $room.', ' : 'Photo of ').$listing->displayAddress());
    }

    /** A privacy-friendly embed address for YouTube and Vimeo links, or null. */
    private function embed(string $url): ?string
    {
        if (preg_match('~(?:youtube\.com/(?:watch\?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{6,15})~', $url, $m) === 1) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d{5,12})~', $url, $m) === 1) {
            return 'https://player.vimeo.com/video/'.$m[1].'?dnt=1';
        }

        return null;
    }
}
