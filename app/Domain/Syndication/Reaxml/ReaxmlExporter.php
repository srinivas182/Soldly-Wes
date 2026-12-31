<?php

namespace App\Domain\Syndication\Reaxml;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Contact\Phone;
use App\Domain\Listing\AccessibilityText;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\SoldlyRoute;
use App\Domain\Voice\Models\ListingPhoneLine;
use Carbon\CarbonInterface;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\DB;

/**
 * Builds REAXML (realestate.com.au's listing format, accepted by most Australian portals)
 * exactly as docs/integrations/reaxml-mapping.md describes. Seller contact details are never
 * included: the contact is always the agency (or the licensed partner agency for private sales).
 */
class ReaxmlExporter
{
    /** Image ids in REAXML order: the main image, then a to z, then aa onwards. Up to 36. */
    private const IMAGE_IDS = ['m', 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'n', 'o', 'p', 'q', 'r', 's', 't', 'u', 'v', 'w', 'x', 'y', 'z', 'aa', 'ab', 'ac', 'ad', 'ae', 'af', 'ag', 'ah', 'ai', 'aj'];

    /** SoldSolo feature codes to REAXML elements, under features or ecoFriendly. */
    public const FEATURES = [
        'air_conditioning' => ['features', 'airConditioning'],
        'ducted_heating' => ['features', 'ductedHeating'],
        'built_in_wardrobes' => ['features', 'builtInRobes'],
        'dishwasher' => ['features', 'dishwasher'],
        'study' => ['features', 'study'],
        'floorboards' => ['features', 'floorboards'],
        'open_fireplace' => ['features', 'openFirePlace'],
        'gym' => ['features', 'gym'],
        'alarm_system' => ['features', 'alarmSystem'],
        'intercom' => ['features', 'intercom'],
        'broadband' => ['features', 'broadband'],
        'pay_tv' => ['features', 'payTV'],
        'rumpus_room' => ['features', 'rumpusRoom'],
        'swimming_pool' => ['features', 'poolInGround'],
        'spa' => ['features', 'outsideSpa'],
        'balcony' => ['features', 'balcony'],
        'deck' => ['features', 'deck'],
        'courtyard' => ['features', 'courtyard'],
        'outdoor_entertaining' => ['features', 'outdoorEnt'],
        'fully_fenced' => ['features', 'fullyFenced'],
        'remote_garage' => ['features', 'remoteGarage'],
        'secure_parking' => ['features', 'secureParking'],
        'shed' => ['features', 'shed'],
        'tennis_court' => ['features', 'tennisCourt'],
        // Sprint 71.1: heating and cooling items and the workshop, matching socialrealestate.ai's list.
        'split_system' => ['features', 'splitSystemAirCon'],
        'reverse_cycle' => ['features', 'reverseCycleAirCon'],
        'evaporative_cooling' => ['features', 'evaporativeCooling'],
        'ducted_cooling' => ['features', 'ductedCooling'],
        'hydronic_heating' => ['features', 'hydronicHeating'],
        'gas_heating' => ['features', 'gasHeating'],
        'workshop' => ['features', 'workshop'],
        'solar_panels' => ['ecoFriendly', 'solarPanels'],
        'solar_hot_water' => ['ecoFriendly', 'solarHotWater'],
        'water_tank' => ['ecoFriendly', 'waterTank'],
        'greywater_system' => ['ecoFriendly', 'greyWaterSystem'],
    ];

    /** SoldSolo property types to REAXML category names. */
    public const CATEGORIES = [
        'house' => 'House', 'unit' => 'Unit', 'apartment' => 'Apartment', 'townhouse' => 'Townhouse', 'villa' => 'Villa',
        'duplex_semi_detached' => 'DuplexSemi-detached', 'terrace' => 'Terrace', 'studio' => 'Studio', 'flat' => 'Flat',
        'acreage_semi_rural' => 'AcreageSemi-rural', 'block_of_units' => 'BlockOfUnits', 'retirement' => 'Retirement',
        'serviced_apartment' => 'ServicedApartment', 'residential_land' => 'Residential',
        'rural_land' => 'Lifestyle', 'farm' => 'MixedFarming', 'cropping' => 'Cropping', 'dairy' => 'Dairy', 'livestock' => 'Livestock', 'horticulture' => 'Horticulture',
        'retail' => 'Retail', 'office' => 'Offices', 'industrial_warehouse' => 'Industrial/Warehouse', 'hotel_leisure' => 'Hotel/Leisure',
        'medical_consulting' => 'Medical/Consulting', 'showroom' => 'Showrooms/Bulky Goods', 'other' => 'Other', 'business' => 'Other',
    ];

    private const TIMEZONES = ['WA' => 'Australia/Perth', 'SA' => 'Australia/Adelaide', 'NT' => 'Australia/Darwin', 'QLD' => 'Australia/Brisbane'];

    public function __construct(private readonly PublicListings $public) {}

    /**
     * A full propertyList document.
     *
     * @param  iterable<Listing>  $listings
     * @param  int|null  $accountAgencyId  the agency whose portal account sends it: Soldly's partner agency names the listing's agency (Sprint 31.1)
     */
    public function document(iterable $listings, ?string $portalAgencyId, ?int $accountAgencyId = null): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $doc->appendChild($doc->implementation->createDocumentType('propertyList', '', 'http://reaxml.realestate.com.au/propertyList.dtd'));
        $root = $doc->createElement('propertyList');
        $root->setAttribute('date', now('Australia/Sydney')->format('Y-m-d-H:i:s'));
        $doc->appendChild($root);
        foreach ($listings as $listing) {
            $root->appendChild($this->element($doc, $listing, $portalAgencyId, $accountAgencyId));
        }

        return (string) $doc->saveXML();
    }

    /** The portal's unique id for this listing: kept from an import, else SoldSolo's own id. */
    public static function uniqueId(Listing $listing): string
    {
        return $listing->reaxml_unique_id ?? $listing->public_id;
    }

    public function element(DOMDocument $doc, Listing $listing, ?string $portalAgencyId, ?int $accountAgencyId = null): DOMElement
    {
        $throughSoldly = $accountAgencyId !== null && $listing->agency_id !== null && $listing->agency_id !== $accountAgencyId;
        $rental = $listing->listing_type === ListingType::Rental;
        $el = $doc->createElement($listing->category->reaxmlElement($listing->listing_type));
        $el->setAttribute('modTime', $this->time($listing->updated_at ?? now(), $listing->state));
        $el->setAttribute('status', $listing->status->reaxmlStatus());

        $this->text($doc, $el, 'agentID', $portalAgencyId ?? '');
        $this->text($doc, $el, 'uniqueID', self::uniqueId($listing));

        // Withdrawn or off-market listings need only the ids and status.
        if (! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer, ListingStatus::Sold, ListingStatus::Leased], true)) {
            return $el;
        }

        if ($listing->category === PropertyCategory::Residential && ! $rental && $listing->status === ListingStatus::UnderOffer) {
            $this->text($doc, $el, 'underOffer', null, ['value' => 'yes']);
        }
        if ($listing->category === PropertyCategory::Commercial) {
            $this->text($doc, $el, 'commercialListingType', null, ['value' => $rental ? 'lease' : 'sale']);
        }

        $this->agents($doc, $el, $listing, $throughSoldly);
        $this->price($doc, $el, $listing, $rental);
        $this->address($doc, $el, $listing);
        $this->category($doc, $el, $listing);

        $this->text($doc, $el, 'headline', (string) $listing->headline);
        // Under Soldly's account the ad names the listing's agency, its licence and the agent (Sprint 31.1).
        $credit = $throughSoldly ? SoldlyRoute::credit($listing) : null;
        // Sprint 71.1: the accessibility sentence, so the home shows in realestate.com.au's accessibility filters.
        $this->text($doc, $el, 'description', AccessibilityText::withDescription($listing).($credit !== null ? "\n\n".$credit : ''));

        if (! in_array($listing->category, [PropertyCategory::Land, PropertyCategory::Business], true)) {
            $this->features($doc, $el, $listing);
        }
        if ($listing->land_area !== null) {
            $land = $doc->createElement('landDetails');
            $unit = match ($listing->land_area_unit) {
                'hectare', 'ha' => 'hectare',
                'acre' => 'acre',
                default => 'squareMeter',
            };
            $this->text($doc, $land, 'area', $this->number((float) $listing->land_area), ['unit' => $unit]);
            $el->appendChild($land);
        }
        if ($listing->building_area !== null || $listing->energy_rating !== null) {
            $building = $doc->createElement('buildingDetails');
            if ($listing->building_area !== null) {
                $this->text($doc, $building, 'area', $this->number((float) $listing->building_area), ['unit' => 'squareMeter']);
            }
            if ($listing->energy_rating !== null) {
                $this->text($doc, $building, 'energyRating', $this->number((float) $listing->energy_rating));
            }
            $el->appendChild($building);
        }

        $this->inspections($doc, $el, $listing);
        $this->media($doc, $el, $listing);

        return $el;
    }

    private function agents(DOMDocument $doc, DOMElement $el, Listing $listing, bool $throughSoldly = false): void
    {
        // Under Soldly's account the agent's own ID there (Sprint 32.2) puts their photo and details on the ad.
        $soldlyAgentId = $throughSoldly && $listing->agency_id !== null && $listing->lead_agent_id !== null && ($rea = Portal::query()->where('key', 'rea')->first()) !== null
            ? SoldlyRoute::agentId($listing->agency_id, $rea, $listing->lead_agent_id) : null;
        $agencyId = $listing->agency_id ?? (config('syndication.house_agency_id') !== null ? (int) config('syndication.house_agency_id') : null);
        $agency = $agencyId !== null ? Agency::query()->find($agencyId) : null;
        $relay = config('syndication.enquiry_relay_domain');
        $relayEmail = is_string($relay) && $relay !== '' ? "listing-{$listing->public_id}@{$relay}" : null;

        $contacts = [];
        // Agency listings name the listing agent; private sales name the agency, never the seller.
        if ($listing->seller_id === null && $listing->lead_agent_id !== null && ($agent = $listing->leadAgent) !== null) {
            $profile = $agency !== null ? AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('user_id', $agent->id)->first() : null;
            $contacts[] = ['name' => (string) $agent->name, 'phone' => $profile->phone ?? $agency?->phone, 'email' => $relayEmail ?? (string) $agent->email];
        } elseif ($agency !== null) {
            $contacts[] = ['name' => (string) $agency->name, 'phone' => $agency->phone, 'email' => $relayEmail ?? $agency->email];
        }

        // A dedicated AI phone line (Sprint 16.2) answers buyers' calls from the portals too.
        $line = ListingPhoneLine::query()->where('listing_id', $listing->id)->where('status', 'active')->where('kind', 'dedicated')->value('number');
        if (is_string($line)) {
            $contacts = $contacts === [] ? [['name' => 'Private seller', 'phone' => Phone::display($line), 'email' => $relayEmail]] : array_map(fn (array $c) => [...$c, 'phone' => Phone::display($line)], $contacts);
        }
        foreach ($contacts as $i => $contact) {
            $agentEl = $doc->createElement('listingAgent');
            $agentEl->setAttribute('id', (string) ($i + 1));
            if ($soldlyAgentId !== null) { // one contact at most: the lead agent
                $this->text($doc, $agentEl, 'agentID', $soldlyAgentId);
            }
            $this->text($doc, $agentEl, 'name', $contact['name']);
            if ($contact['phone'] !== null) {
                $this->text($doc, $agentEl, 'telephone', $contact['phone'], ['type' => 'BH']);
            }
            if ($contact['email'] !== null) {
                $this->text($doc, $agentEl, 'email', $contact['email']);
            }
            $el->appendChild($agentEl);
        }
    }

    private function price(DOMDocument $doc, DOMElement $el, Listing $listing, bool $rental): void
    {
        $view = $this->public->price($listing);
        if ($rental) {
            if ($listing->rent_per_week !== null) {
                $this->text($doc, $el, 'rent', (string) $listing->rent_per_week, ['period' => 'weekly', 'display' => 'yes']);
            }
            if ($listing->bond !== null) {
                $this->text($doc, $el, 'bond', (string) $listing->bond);
            }
            if ($listing->available_from !== null) {
                $this->text($doc, $el, 'dateAvailable', $listing->available_from->format('Y-m-d'));
            }

            return;
        }

        $hidden = ! $listing->show_price || $listing->price_mode === 'hidden';
        if ($listing->price_min !== null) {
            $this->text($doc, $el, 'price', (string) $listing->price_min, ['display' => $hidden ? 'no' : 'yes']);
        }
        if ($listing->status !== ListingStatus::Sold) {
            $this->text($doc, $el, 'priceView', $hidden ? 'Contact agent' : $view);
        }
        if ($listing->sale_method === SaleMethod::Auction && $listing->auction_at !== null) {
            $this->text($doc, $el, 'auction', null, ['date' => $listing->auction_at->copy()->setTimezone($this->zone($listing->state))->format('Y-m-d\TH:i:s')]);
        }
        if ($listing->status === ListingStatus::Sold) {
            $sold = $doc->createElement('soldDetails');
            if ($listing->sold_price !== null) {
                $this->text($doc, $sold, 'soldPrice', (string) $listing->sold_price, ['display' => $listing->sold_price_disclosed ? 'yes' : 'no']);
            }
            $this->text($doc, $sold, 'soldDate', ($listing->sold_at ?? now())->format('Y-m-d'));
            $el->appendChild($sold);
        }
    }

    private function address(DOMDocument $doc, DOMElement $el, Listing $listing): void
    {
        $address = $doc->createElement('address');
        $address->setAttribute('display', $listing->display_street_address ? 'yes' : 'no');
        if ($listing->unit_number !== null) {
            $this->text($doc, $address, 'subNumber', $listing->unit_number);
        }
        $this->text($doc, $address, 'streetNumber', (string) $listing->street_number);
        $this->text($doc, $address, 'street', (string) $listing->street_name);
        $this->text($doc, $address, 'suburb', $listing->suburb_name, ['display' => 'yes']);
        $this->text($doc, $address, 'state', $listing->state);
        $this->text($doc, $address, 'postcode', $listing->postcode);
        $this->text($doc, $address, 'country', 'AUS');
        $el->appendChild($address);
    }

    private function category(DOMDocument $doc, DOMElement $el, Listing $listing): void
    {
        $name = self::CATEGORIES[$listing->property_type] ?? 'Other';
        $tag = match ($listing->category) {
            PropertyCategory::Land => 'landCategory',
            PropertyCategory::Rural => 'ruralCategory',
            PropertyCategory::Commercial => 'commercialCategory',
            PropertyCategory::Business => 'businessCategory',
            default => 'category',
        };
        $attributes = ['name' => $name];
        if (in_array($tag, ['commercialCategory', 'businessCategory'], true)) {
            $attributes = ['id' => '1', 'name' => $name];
        }
        $this->text($doc, $el, $tag, null, $attributes);
    }

    private function features(DOMDocument $doc, DOMElement $el, Listing $listing): void
    {
        $features = $doc->createElement('features');
        foreach (['bedrooms' => $listing->bedrooms, 'bathrooms' => $listing->bathrooms, 'ensuite' => $listing->ensuites, 'toilets' => $listing->toilets, 'garages' => $listing->garages, 'carports' => $listing->carports] as $tag => $value) {
            if ($value !== null) {
                $this->text($doc, $features, $tag, (string) $value);
            }
        }
        if ($listing->car_spaces !== null) {
            $open = $listing->car_spaces - (int) $listing->garages - (int) $listing->carports;
            if ($open > 0) {
                $this->text($doc, $features, 'openSpaces', (string) $open);
            }
        }
        $eco = $doc->createElement('ecoFriendly');
        foreach ($listing->features ?? [] as $code) {
            if (isset(self::FEATURES[$code])) {
                [$group, $tag] = self::FEATURES[$code];
                $this->text($doc, $group === 'features' ? $features : $eco, $tag, 'yes');
            }
        }
        $el->appendChild($features);
        if ($eco->hasChildNodes()) {
            $el->appendChild($eco);
        }
    }

    private function inspections(DOMDocument $doc, DOMElement $el, Listing $listing): void
    {
        $rows = DB::table('inspections')->where('listing_id', $listing->id)->where('type', 'open_home')->whereNull('cancelled_at')->where('starts_at', '>', now())->orderBy('starts_at')->limit(10)->get();
        if ($rows->isEmpty()) {
            return;
        }
        $times = $doc->createElement('inspectionTimes');
        $zone = $this->zone($listing->state);
        foreach ($rows as $row) {
            $start = now()->parse((string) $row->starts_at)->setTimezone($zone);
            $end = now()->parse((string) $row->ends_at)->setTimezone($zone);
            $this->text($doc, $times, 'inspection', $start->format('d-M-Y g:ia').' to '.$end->format('g:ia'));
        }
        $el->appendChild($times);
    }

    private function media(DOMDocument $doc, DOMElement $el, Listing $listing): void
    {
        $storefront = $listing->agency_id !== null
            ? Storefront::query()->where('agency_id', $listing->agency_id)->first()
            : Storefront::query()->where('is_house', true)->first();
        $absolute = fn (string $path): string => $storefront !== null ? $storefront->url($path) : $path;

        $objects = $doc->createElement('objects');
        $media = $listing->media()->orderBy('position')->get();
        $photos = $media->where('type', MediaType::Photo)->filter(fn (ListingMedia $m) => isset($m->variant_paths['large']))->values();
        foreach ($photos->take(count(self::IMAGE_IDS)) as $i => $photo) {
            $this->text($doc, $objects, 'img', null, [
                'id' => self::IMAGE_IDS[$i],
                'modTime' => $this->time($photo->updated_at ?? now(), $listing->state),
                'url' => $absolute($this->public->photoUrl($listing, $photo, 'large')),
                'format' => 'jpg',
            ]);
        }
        $plans = $media->where('type', MediaType::FloorPlan)->filter(fn (ListingMedia $m) => $m->mime_type !== 'application/pdf' && isset($m->variant_paths['large']))->values();
        foreach ($plans->take(2) as $i => $plan) {
            $this->text($doc, $objects, 'floorplan', null, [
                'id' => (string) ($i + 1),
                'modTime' => $this->time($plan->updated_at ?? now(), $listing->state),
                'url' => $absolute($this->public->photoUrl($listing, $plan, 'large')),
                'format' => 'jpg',
            ]);
        }
        $el->appendChild($objects);

        if (($video = $media->firstWhere('type', MediaType::Video)) !== null && $video->url !== null) {
            $this->text($doc, $el, 'videoLink', null, ['href' => $video->url]);
        }
        if (($tour = $media->firstWhere('type', MediaType::VirtualTour)) !== null && $tour->url !== null) {
            $this->text($doc, $el, 'externalLink', null, ['href' => $tour->url]);
        }
    }

    /**
     * @param  array<string, string>  $attributes
     */
    private function text(DOMDocument $doc, DOMElement $parent, string $tag, ?string $value, array $attributes = []): void
    {
        $child = $doc->createElement($tag);
        if ($value !== null) {
            $child->appendChild($doc->createTextNode($value));
        }
        foreach ($attributes as $name => $attr) {
            $child->setAttribute($name, $attr);
        }
        $parent->appendChild($child);
    }

    private function time(CarbonInterface $time, string $state): string
    {
        return $time->copy()->setTimezone($this->zone($state))->format('Y-m-d-H:i:s');
    }

    private function zone(string $state): string
    {
        return self::TIMEZONES[$state] ?? 'Australia/Sydney';
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
