<?php

namespace App\Domain\Feeds\Writers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Feeds\ExchangeRates;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use DOMDocument;
use DOMElement;

/**
 * Juwai's standard XML (Sprint 13.3). Juwai wants prices in US dollars (between US$20,000 and
 * US$80 billion), areas with a unit, the address with latitude and longitude, and JPG photos of
 * at least 800 × 600. Prices are converted at the Reserve Bank's latest daily rate, and the
 * agent sees the conversion. Element names follow Juwai's published feed guide; Juwai confirms
 * the feed with a test agency before launch.
 */
class JuwaiWriter implements FeedWriter
{
    public const MIN_USD = 20000;

    public const MAX_USD = 80000000000;

    public function __construct(private readonly ExchangeRates $rates) {}

    public function write(array $listings, Agency $agency): string
    {
        $rate = $this->rates->audUsd();
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->createElement('listings');
        $root->setAttribute('generated', now()->toIso8601String());
        $root->setAttribute('aud_usd', (string) $rate);
        $doc->appendChild($root);
        foreach ($listings as $listing) {
            $root->appendChild($this->listing($doc, $listing, $agency, $rate));
        }

        return (string) $doc->saveXML();
    }

    /** US dollars for the listing's price, or null when it has none Juwai can use. */
    public static function usd(Listing $listing, float $rate): ?int
    {
        $aud = $listing->listing_type === ListingType::Rental ? null : ($listing->price_min ?? $listing->price_max);

        return $aud !== null ? (int) round($aud * $rate, -2) : null;
    }

    public function problems(Listing $listing): array
    {
        $problems = [];
        if ($listing->listing_type === ListingType::Rental) {
            $problems[] = 'Juwai takes homes for sale only.';
        } elseif ($listing->price_min === null || $listing->price_mode === 'hidden') {
            $problems[] = 'Juwai needs a price. Add one, or show a price range instead of "contact agent".';
        } elseif (($usd = self::usd($listing, $this->rates->audUsd())) !== null && ($usd < self::MIN_USD || $usd > self::MAX_USD)) {
            $problems[] = 'Juwai only takes prices between US$20,000 and US$80 billion.';
        }
        if ($listing->latitude === null || $listing->longitude === null) {
            $problems[] = 'Juwai needs the map location. Check the address.';
        }
        if (! $listing->media()->where('type', MediaType::Photo->value)->exists()) {
            $problems[] = 'Juwai needs at least one photo.';
        }

        return $problems;
    }

    private function listing(DOMDocument $doc, Listing $listing, Agency $agency, float $rate): DOMElement
    {
        $el = $doc->createElement('listing');
        $this->text($doc, $el, 'id', $listing->public_id);
        $this->text($doc, $el, 'lastmodified', ($listing->updated_at ?? now())->format('Y-m-d'));
        $this->text($doc, $el, 'status', in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true) ? 'active' : 'inactive');
        $this->text($doc, $el, 'propertytype', $listing->property_type);
        $price = $doc->createElement('price');
        $price->setAttribute('display', $listing->show_price && $listing->price_mode !== 'hidden' ? 'yes' : 'no');
        $this->text($doc, $price, 'price', (string) self::usd($listing, $rate));
        $this->text($doc, $price, 'currency', 'USD');
        $el->appendChild($price);
        foreach (['bedrooms' => $listing->bedrooms, 'bathrooms' => $listing->bathrooms, 'carspaces' => $listing->car_spaces] as $name => $value) {
            if ($value !== null) {
                $this->text($doc, $el, $name, (string) $value);
            }
        }
        if ($listing->land_area !== null) {
            $area = $this->text($doc, $el, 'landarea', (string) (float) $listing->land_area);
            $area->setAttribute('unit', in_array($listing->land_area_unit, ['hectare', 'ha'], true) ? 'HA' : ($listing->land_area_unit === 'acre' ? 'AC' : 'sqm'));
        }
        $address = $doc->createElement('address');
        $address->setAttribute('display', $listing->display_street_address ? 'yes' : 'no');
        if ($listing->display_street_address) {
            $this->text($doc, $address, 'streetno', trim(($listing->unit_number !== null ? $listing->unit_number.'/' : '').$listing->street_number));
            $this->text($doc, $address, 'street', (string) $listing->street_name);
        }
        $this->text($doc, $address, 'locality', $listing->suburb_name);
        $this->text($doc, $address, 'region', $listing->state);
        $this->text($doc, $address, 'postcode', $listing->postcode);
        $this->text($doc, $address, 'country', 'AU');
        $this->text($doc, $address, 'latitude', (string) $listing->latitude);
        $this->text($doc, $address, 'longitude', (string) $listing->longitude);
        $el->appendChild($address);
        $this->cdata($doc, $el, 'title', (string) $listing->headline)->setAttribute('lang', 'en');
        $this->cdata($doc, $el, 'description', (string) $listing->description)->setAttribute('lang', 'en');
        $images = $doc->createElement('images');
        foreach ($listing->media()->whereIn('type', [MediaType::Photo->value, MediaType::FloorPlan->value])->orderBy('position')->limit(36)->get() as $media) {
            /** @var ListingMedia $media */
            $url = $this->juwaiPhoto($media);
            if ($url !== null) {
                $this->text($doc, $images, $media->type === MediaType::FloorPlan ? 'floorplan' : 'image', $url);
            }
        }
        $el->appendChild($images);
        $contact = $doc->createElement('agent');
        $this->text($doc, $contact, 'agency', $agency->name);
        $this->text($doc, $contact, 'email', (string) $agency->email);
        $this->text($doc, $contact, 'phone', (string) $agency->phone);
        $el->appendChild($contact);

        return $el;
    }

    /** The 4:3 copy made for Juwai (Sprint 13.5), or the photo itself until it exists. */
    private function juwaiPhoto(ListingMedia $media): ?string
    {
        $path = $media->variant_paths['juwai'] ?? null;

        return $path !== null ? app(MediaStore::class)->url($path, 60 * 24 * 7) : $media->publicUrl();
    }

    private function text(DOMDocument $doc, DOMElement $parent, string $name, string $value): DOMElement
    {
        $el = $doc->createElement($name);
        $el->appendChild($doc->createTextNode($value));
        $parent->appendChild($el);

        return $el;
    }

    private function cdata(DOMDocument $doc, DOMElement $parent, string $name, string $value): DOMElement
    {
        $el = $doc->createElement($name);
        $el->appendChild($doc->createCDATASection(str_replace(']]>', ']]]]><![CDATA[>', $value)));
        $parent->appendChild($el);

        return $el;
    }
}
