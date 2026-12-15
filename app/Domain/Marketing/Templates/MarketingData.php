<?php

namespace App\Domain\Marketing\Templates;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Brand\BrandKits;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Storefront\Branding\Colours;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Everything a marketing piece shows, gathered once: the storefront's brand and contact
 * details, and the listing's words, facts and photos. Seller contact details are never included.
 */
class MarketingData
{
    public function __construct(private readonly MediaStore $store, private readonly PublicListings $public, private readonly BrandKits $brands) {}

    private function soldWithoutConsent(Listing $listing): bool
    {
        return $listing->agency_id !== null && $listing->status === ListingStatus::Sold && $listing->just_sold_consent !== true;
    }

    public function storefrontFor(Listing $listing): ?Storefront
    {
        return $listing->agency_id !== null
            ? Storefront::query()->where('agency_id', $listing->agency_id)->first()
            : Storefront::query()->where('is_house', true)->first();
    }

    /**
     * @return array{brand: array{name: string, colour: string, text: string, logo: string|null, lines: list<string>, fonts: array{heading: string, body: string}, secondary: string|null, accent: string|null, disclaimer: string|null}, listing: array{headline: string, price: string, address: string, suburb: string, type: string, status: string, facts: list<string>, description: string, features: list<string>, photos: list<string>, photos_altered: list<bool>, plan: string|null, url: string, short_url: string, rental: bool, estimate_url: string, agent: array{name: string, title: string|null, phone: string|null, email: string, photo: string|null}|null}}
     */
    public function for(Listing $listing): array
    {
        $storefront = $this->storefrontFor($listing);
        $agency = $listing->agency_id !== null ? Agency::query()->find($listing->agency_id) : null;
        $brand = $this->brands->forListing($listing);
        $colour = $brand->colour();

        $lines = [];
        if ($agency !== null) {
            foreach ($brand->legalLines() as $line) {
                $lines[] = $line;
            }
            $contact = array_filter([$agency->phone, $agency->email]);
            if ($contact !== []) {
                $lines[] = implode('  ·  ', $contact);
            }
        } else {
            $lines[] = 'Private sale. Enquire online and the owner will reply.';
        }

        $logo = $brand->logoBytesOnColour();

        $photos = [];
        $altered = [];
        foreach ($listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->limit(8)->get() as $photo) {
            /** @var ListingMedia $photo */
            $bytes = $this->store->get($photo->variant_paths['large'] ?? (string) $photo->path);
            if ($bytes !== null) {
                $photos[] = $bytes;
                $altered[] = (bool) $photo->is_digitally_altered; // labelled on social images (Sprint 46.3)
            }
        }
        $plan = null;
        $planMedia = $listing->media()->where('type', MediaType::FloorPlan->value)->where('mime_type', 'image/jpeg')->orderBy('position')->first();
        if ($planMedia !== null) {
            $plan = $this->store->get($planMedia->variant_paths['large'] ?? (string) $planMedia->path);
        }

        $features = [];
        foreach ((array) config('listing.features') as $items) {
            foreach ((array) $items as $key => $label) {
                if (in_array($key, $listing->features ?? [], true)) {
                    $features[] = (string) $label;
                }
            }
        }
        foreach ($listing->highlights ?? [] as $highlight) {
            $features[] = Str::ucfirst((string) $highlight);
        }

        $facts = array_values(array_filter([
            $listing->bedrooms ? $listing->bedrooms.' bed'.($listing->bedrooms === 1 ? '' : 's') : null,
            $listing->bathrooms ? $listing->bathrooms.' bath'.($listing->bathrooms === 1 ? '' : 's') : null,
            $listing->car_spaces ? $listing->car_spaces.' car'.($listing->car_spaces === 1 ? '' : 's') : null,
            $listing->land_area !== null ? number_format((float) $listing->land_area).' m² land' : null,
        ]));

        $path = $this->public->path($listing);
        $url = $storefront !== null ? $storefront->url($path) : $path;
        // Just-sold pieces send neighbours to the storefront's price estimate, tagged so leads
        // can be traced back to this sale (Sprint 12.5).
        $estimate = ($storefront !== null ? $storefront->url('/estimate') : '/estimate').'?from=just-sold&listing='.$listing->public_id;

        // The listing agent, for agency pieces (their details are public on the listing page).
        $agent = null;
        if ($agency !== null && $listing->lead_agent_id !== null) {
            $user = User::query()->find($listing->lead_agent_id);
            $profile = AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('user_id', $listing->lead_agent_id)->first();
            if ($user !== null) {
                $agent = [
                    'name' => $user->name,
                    'title' => $profile?->title,
                    'phone' => $profile->phone ?? $user->phone,
                    'email' => $user->email,
                    'photo' => $profile?->photo_path !== null ? Storage::disk('public')->get($profile->photo_path) : null,
                ];
            }
        }

        return [
            'brand' => [
                'name' => $brand->name,
                'colour' => $colour,
                'text' => Colours::textOn($colour),
                'logo' => $logo,
                'lines' => $lines,
                'fonts' => ['heading' => $brand->headingFont, 'body' => $brand->bodyFont],
                'secondary' => $brand->secondary,
                'accent' => $brand->accent,
                'disclaimer' => $brand->disclaimer,
            ],
            'listing' => [
                'headline' => (string) ($listing->headline ?? $this->public->typeLabel($listing).' in '.$listing->suburb_name),
                'price' => $this->soldWithoutConsent($listing) ? 'Sold' : $this->public->price($listing),
                // Just sold: the address and price only when the vendor agreed (Sprint 12.5).
                'address' => $this->soldWithoutConsent($listing) ? 'Sold in '.$listing->suburb_name : $listing->displayAddress(),
                'suburb' => $listing->suburb_name,
                'type' => $this->public->typeLabel($listing),
                'status' => $listing->status->value,
                'facts' => $facts,
                'description' => (string) $listing->description,
                'features' => array_slice($features, 0, 18),
                'photos' => $photos,
                'photos_altered' => $altered,
                'plan' => $plan,
                'url' => $url,
                'short_url' => (string) preg_replace('#^https?://#', '', $storefront !== null ? $storefront->url('/') : ''),
                'rental' => $listing->listing_type === ListingType::Rental,
                'estimate_url' => $estimate,
                'agent' => $agent,
            ],
        ];
    }

    /** The word for a signboard or social image in this moment. */
    public static function banner(string $moment, bool $rental): string
    {
        return match ($moment) {
            'under_offer' => 'Under offer',
            'sold' => $rental ? 'Leased' : 'Sold',
            'price_update' => 'New price',
            default => $rental ? 'For rent' : 'Just listed',
        };
    }

    /**
     * Moments that fit the listing's status now.
     *
     * @return list<string>
     */
    public static function moments(Listing $listing): array
    {
        return match ($listing->status) {
            ListingStatus::UnderOffer => ['under_offer'],
            ListingStatus::Sold, ListingStatus::Leased => ['sold'],
            default => $listing->listing_type === ListingType::Rental ? ['just_listed'] : ['just_listed', 'price_update'],
        };
    }
}
