<?php

namespace App\Domain\Syndication\Reaxml;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\PortalAccounts;
use App\Support\Brand;

/**
 * What a portal would reject, found before anything is sent. Each problem says what is wrong
 * in plain English and which part of the studio fixes it. "blocks" problems hold this portal
 * only; the others still go. Warnings (blocks: false) are sent anyway.
 */
class PortalChecks
{
    /** REAXML takes at most this many photos. */
    public const MAX_PHOTOS = 36;

    /**
     * @return list<array{key: string, message: string, fix: string|null, blocks: bool}>
     */
    public function for(Listing $listing, Portal $portal): array
    {
        $problems = [];
        $add = function (string $key, string $message, ?string $fix, bool $blocks = true) use (&$problems): void {
            $problems[] = ['key' => $key, 'message' => $message, 'fix' => $fix, 'blocks' => $blocks];
        };
        $name = $portal->name;
        if ($listing->country !== 'AU') {
            $add('country', "{$name} takes Australian homes only.", null); // US listings (Sprint 18.5)
        }

        $agencyId = $listing->agency_id ?? (config('syndication.house_agency_id') !== null ? (int) config('syndication.house_agency_id') : null);
        $agency = $agencyId !== null ? Agency::query()->find($agencyId) : null;
        if ($agency === null) {
            $add('agency', "{$name} only accepts listings from a licensed agency. The partner agency for private sales has not been set up yet.", null);
        } elseif (! $agency->canPublishToPortals()) {
            $add('licence', 'Waiting for the '.Brand::name()." team to verify the agency's licence. Listings go to {$name} as soon as it is verified.", null);
        }

        if ($agency !== null && $agency->canPublishToPortals() && app(PortalAccounts::class)->for($listing, $portal) === null) {
            $add('not_connected', $listing->agency_id === null
                ? 'The '.Brand::name()." team is connecting {$name}. Your listing goes there as soon as it is; you don't need to do anything." // Sprint 71.12
                : "{$name} is not connected yet. Connect it on the Portals page (the agency's {$name} ID).", null);
        } elseif (! $portal->isReady()) {
            $add('not_ready', "{$name} has not confirmed ".Brand::name()."'s feed yet. The listing goes as soon as it does.", null);
        }

        $photos = $listing->media()->where('type', MediaType::Photo->value)->count();
        if ($photos === 0) {
            $add('photos', "Add at least one photo. {$name} does not show listings without photos.", 'photos');
        } elseif ($photos > self::MAX_PHOTOS) {
            $add('too_many_photos', 'Only the first '.self::MAX_PHOTOS." photos go to {$name}. Put the best ones first.", 'photos', false);
        }
        $small = $listing->media()->where('type', MediaType::Photo->value)->get()->filter(fn ($m) => collect($m->checks ?? [])->contains('key', 'too_small'))->count();
        if ($small > 0) {
            $add('small_photos', "{$small} photo".($small === 1 ? ' is' : 's are')." smaller than 800 × 600, so {$name} will refuse ".($small === 1 ? 'it' : 'them').'. Replace '.($small === 1 ? 'it' : 'them').' with the original from your phone or camera.', 'photos', false);
        }
        if ($listing->media()->where('type', MediaType::FloorPlan->value)->where('mime_type', 'application/pdf')->exists()) {
            $add('pdf_floor_plan', "Floor plans in PDF are not sent to {$name}. Upload the floor plan as a JPEG or PNG image.", 'photos', false);
        }

        if ($listing->street_name === null || $listing->street_name === '' || $listing->suburb_name === '' || $listing->postcode === '') {
            $add('address', 'Add the full address. It can still be hidden from buyers.', 'property');
        } elseif (($listing->street_number === null || $listing->street_number === '') && $listing->category !== PropertyCategory::Land && $listing->category !== PropertyCategory::Rural) {
            $add('street_number', 'Add the street number. It can still be hidden from buyers.', 'property');
        }

        if ($listing->listing_type === ListingType::Rental) {
            if ($listing->rent_per_week === null) {
                $add('rent', 'Add the weekly rent.', 'price');
            }
        } elseif ($listing->price_min === null && $listing->price_mode !== 'hidden') {
            $add('price', "Add a price, or choose to hide it. {$name} needs a price to place the listing in buyers' searches, even when it is hidden.", 'price');
        }
        if ($portal->connector === 'juwai' && $listing->listing_type !== ListingType::Rental && $listing->price_min !== null && $listing->price_mode === 'hidden') {
            $add('juwai_price', 'Juwai needs a price buyers can see, so a hidden or "contact agent" price can’t go there. Show a price range instead; it can be wide.', 'price');
        }
        if ($portal->connector === 'juwai' && ($listing->latitude === null || $listing->longitude === null)) {
            $add('juwai_location', 'Juwai needs the map location. Check the address so '.Brand::name().' can find it on the map.', 'property');
        }
        if ($listing->sale_method === SaleMethod::Auction && $listing->auction_at === null) {
            $add('auction', 'Add the auction date and time.', 'price');
        }

        if ($listing->headline === null || trim($listing->headline) === '') {
            $add('headline', 'Add a headline.', 'words');
        }
        if ($listing->description === null || mb_strlen(trim($listing->description)) < 30) {
            $add('description', 'Add a description of at least a few sentences.', 'words');
        }
        if (! array_key_exists($listing->property_type, ReaxmlExporter::CATEGORIES)) {
            $add('category', "Choose a property type {$name} recognises.", 'property');
        }

        return $problems;
    }

    /**
     * @param  list<array{key: string, message: string, fix: string|null, blocks: bool}>  $problems
     */
    public static function blocks(array $problems): bool
    {
        foreach ($problems as $problem) {
            if ($problem['blocks']) {
                return true;
            }
        }

        return false;
    }
}
