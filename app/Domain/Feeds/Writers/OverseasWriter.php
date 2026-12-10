<?php

namespace App\Domain\Feeds\Writers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Feeds\ExchangeRates;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Translations\ListingTranslations;
use App\Domain\Network\Projects\Models\Lot;
use App\Domain\Network\Projects\Models\Project;
use App\Domain\Storefront\Models\Storefront;

/**
 * Overseas portals (Sprint 18.5): Rightmove Overseas, PropertyGuru, Kyero and others. Homes for
 * sale with a price, in the portal's currency at the Reserve Bank's latest rate (the AUD price is
 * also sent), approved translations, and project lots that are still available. Element names
 * follow each portal's feed guide; the portal confirms the feed with a test agency before launch.
 */
abstract class OverseasWriter implements FeedWriter
{
    public function __construct(protected readonly ExchangeRates $rates, protected readonly ListingTranslations $translations, protected readonly PublicListings $public) {}

    /** The portal's currency. */
    abstract public function currency(): string;

    /**
     * @param  list<array<string, mixed>>  $items
     */
    abstract protected function render(array $items, Agency $agency): string;

    public function write(array $listings, Agency $agency): string
    {
        $items = array_map(fn (Listing $l) => $this->fromListing($l), $listings);

        return $this->render([...$items, ...$this->lots($agency)], $agency);
    }

    public function problems(Listing $listing): array
    {
        $problems = [];
        if ($listing->country !== 'AU') {
            $problems[] = 'Overseas portals here are for Australian homes.';
        }
        if ($listing->listing_type === ListingType::Rental) {
            $problems[] = 'Overseas portals take homes for sale only.';
        } elseif ($listing->price_min === null || $listing->price_mode === 'hidden') {
            $problems[] = 'Overseas portals need a price. Add one, or show a price range.';
        }
        if (! $listing->media()->where('type', MediaType::Photo->value)->exists()) {
            $problems[] = 'Overseas portals need at least one photo.';
        }

        return $problems;
    }

    /** Whether the listing is one foreign buyers can generally buy: new, never lived in, or land. */
    public static function foreignBuyable(Listing $listing): bool
    {
        return $listing->new_dwelling || $listing->category === PropertyCategory::Land;
    }

    /** @return array<string, mixed> */
    protected function fromListing(Listing $listing): array
    {
        $aud = $listing->price_min ?? $listing->price_max ?? 0;
        $photos = $listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->limit(30)->get()
            ->map(fn (ListingMedia $m) => $m->publicUrl())->filter()->values()->all();

        return [
            'id' => $listing->public_id, 'status' => in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true) ? 'active' : 'inactive',
            'updated' => ($listing->updated_at ?? now())->format('Y-m-d'), 'type' => $listing->property_type, 'new_build' => self::foreignBuyable($listing),
            'aud' => $aud, 'price' => $this->rates->convert($aud, $this->currency()), 'beds' => $listing->bedrooms, 'baths' => $listing->bathrooms, 'cars' => $listing->car_spaces,
            'built_m2' => $listing->building_area !== null ? (int) $listing->building_area : null, 'land_m2' => $listing->land_area !== null && in_array($listing->land_area_unit, [null, 'sqm', 'm2'], true) ? (int) $listing->land_area : null,
            'town' => $listing->suburb_name, 'region' => $listing->state, 'postcode' => $listing->postcode, 'lat' => $listing->latitude, 'lng' => $listing->longitude,
            'title' => ['en' => (string) $listing->headline, ...array_map(fn (array $t) => (string) $t['headline'], $this->translations->approved($listing))],
            'description' => ['en' => (string) $listing->description, ...array_map(fn (array $t) => $t['description'], $this->translations->approved($listing))],
            'images' => $photos, 'url' => $this->public->absoluteUrl($listing),
        ];
    }

    /** @return list<array<string, mixed>> available lots in the agency's selling projects (Sprint 18.4) */
    protected function lots(Agency $agency): array
    {
        $storefront = Storefront::query()->where('agency_id', $agency->id)->first();
        $out = [];
        foreach (Project::query()->where('agency_id', $agency->id)->where('status', 'selling')->where('country', 'AU')->get() as $project) {
            foreach (Lot::query()->where('project_id', $project->id)->where('status', 'available')->orderBy('id')->get() as $lot) {
                $aud = intdiv($lot->price_cents, 100);
                $out[] = [
                    'id' => 'P'.$project->id.'-'.$lot->id, 'status' => 'active', 'updated' => ($lot->updated_at ?? now())->format('Y-m-d'),
                    'type' => match ($project->kind) {
                        'land' => 'land', 'townhouses' => 'townhouse', 'house_and_land' => 'house', default => 'apartment'
                    }, 'new_build' => true,
                    'aud' => $aud, 'price' => $this->rates->convert($aud, $this->currency()), 'beds' => $lot->bedrooms, 'baths' => $lot->bathrooms, 'cars' => $lot->car_spaces,
                    'built_m2' => $lot->internal_m2, 'land_m2' => $lot->land_m2, 'town' => $project->suburb_name, 'region' => $project->state, 'postcode' => $project->postcode,
                    'lat' => null, 'lng' => null, 'title' => ['en' => "{$project->name}, lot {$lot->lot_number}"], 'description' => ['en' => (string) $project->description],
                    'images' => array_values(array_filter([$project->heroUrl()])), 'url' => $storefront?->url($project->path()) ?? '',
                ];
            }
        }

        return $out;
    }
}
