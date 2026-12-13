<?php

namespace App\Domain\Listing\Import;

use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Syndication\Reaxml\ReaxmlExporter;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use SimpleXMLElement;

/**
 * Reads a REAXML file from another CRM (the format every Australian CRM exports to portals) into
 * plain listing data for the Switch to SoldSolo import. Only listings that are for sale or rent now
 * are imported; sold and leased ones come in as history (Sprint 34.1); withdrawn and off-market ones
 * are counted and skipped.
 */
class ReaxmlParser
{
    public const MAX_BYTES = 20 * 1024 * 1024;

    private const ELEMENTS = [
        'residential' => [ListingType::Sale, PropertyCategory::Residential],
        'rental' => [ListingType::Rental, PropertyCategory::Residential],
        'land' => [ListingType::Sale, PropertyCategory::Land],
        'rural' => [ListingType::Sale, PropertyCategory::Rural],
        'commercial' => [ListingType::Sale, PropertyCategory::Commercial],
        'commercialLand' => [ListingType::Sale, PropertyCategory::Commercial],
        'business' => [ListingType::Sale, PropertyCategory::Business],
    ];

    /**
     * @return list<array{unique_id: string, status: string, address: string, attributes: array<string, mixed>, photos: list<string>, floor_plans: list<string>, agents: list<array{name: string, email: string|null, phone: string|null}>}>
     *
     * @throws InvalidArgumentException when the file is not REAXML
     */
    public function parse(string $xml): array
    {
        if (strlen($xml) > self::MAX_BYTES) {
            throw new InvalidArgumentException('The file is larger than 20 MB. Export fewer listings at a time.');
        }
        if (preg_match('/<!(DOCTYPE|ENTITY)/i', $xml) === 1) {
            throw new InvalidArgumentException('The file contains a document type declaration, which we do not accept. Export it again from your CRM.');
        }
        $previous = libxml_use_internal_errors(true);
        $root = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_use_internal_errors($previous);
        if ($root === false || $root->getName() !== 'propertyList') {
            throw new InvalidArgumentException('That is not a REAXML file. Ask your CRM for its REAXML (realestate.com.au) export.');
        }

        $items = [];
        foreach ($root->children() as $element) {
            $name = $element->getName();
            if (! isset(self::ELEMENTS[$name])) {
                continue;
            }
            $items[] = $this->item($element, ...self::ELEMENTS[$name]);
        }

        return $items;
    }

    /**
     * @return array{unique_id: string, status: string, address: string, attributes: array<string, mixed>, photos: list<string>, floor_plans: list<string>, agents: list<array{name: string, email: string|null, phone: string|null}>}
     */
    private function item(SimpleXMLElement $e, ListingType $type, PropertyCategory $category): array
    {
        $status = strtolower((string) ($e['status'] ?? 'current'));
        $address = $e->address;
        $categoryName = (string) ($e->category['name'] ?? $e->landCategory['name'] ?? $e->ruralCategory['name'] ?? $e->commercialCategory['name'] ?? '');
        $propertyType = $this->propertyType($categoryName, $category);
        $priceShown = strtolower((string) ($e->price['display'] ?? 'yes')) !== 'no';
        $price = $this->int($e->price) ?? $this->int($e->commercialRent);
        $auction = (string) ($e->auction['date'] ?? '');
        $features = $e->features;
        $unitNumber = $this->text($address->subNumber);

        $attributes = [
            'listing_type' => $type,
            'category' => $category,
            'property_type' => $propertyType,
            'sale_method' => $type === ListingType::Rental ? null : ($auction !== '' ? SaleMethod::Auction : SaleMethod::PrivateTreaty),
            'auction_at' => $auction !== '' ? $this->date($auction) : null,
            'unit_number' => $unitNumber,
            'street_number' => $this->text($address->streetNumber),
            'street_name' => $this->text($address->street),
            'suburb_name' => $this->text($address->suburb) ?? '',
            'state' => strtoupper($this->text($address->state) ?? ''),
            'postcode' => $this->text($address->postcode) ?? '',
            'display_street_address' => strtolower((string) ($address['display'] ?? 'yes')) !== 'no',
            'headline' => $this->text($e->headline),
            'description' => $this->text($e->description),
            'price_display' => $this->text($e->priceView),
            'price_mode' => $priceShown ? 'exact' : 'hidden',
            'show_price' => $priceShown,
            'price_min' => $type === ListingType::Rental ? null : $price,
            'price_max' => null,
            'rent_per_week' => $type === ListingType::Rental ? $this->weeklyRent($e->rent) : null,
            'bond' => $this->int($e->bond),
            'bedrooms' => $this->int($features->bedrooms),
            'bathrooms' => $this->int($features->bathrooms),
            'ensuites' => $this->int($features->ensuite),
            'toilets' => $this->int($features->toilets),
            'garages' => $this->int($features->garages),
            'carports' => $this->int($features->carports),
            'car_spaces' => ($this->int($features->garages) ?? 0) + ($this->int($features->carports) ?? 0) + ($this->int($features->openSpaces) ?? 0) ?: null,
            'land_area' => $this->float($e->landDetails->area),
            'land_area_unit' => $this->unit((string) ($e->landDetails->area['unit'] ?? '')),
            'building_area' => $this->float($e->buildingDetails->area),
            'building_area_unit' => 'sqm',
            'features' => $this->features($e),
            'available_from' => $this->text($e->dateAvailable) !== null ? $this->date((string) $e->dateAvailable)?->toDateString() : null,
        ];
        // Sprint 34.1: a sold listing's price and date, kept as history.
        if ($status === 'sold') {
            $sold = $e->soldDetails;
            $soldPrice = $this->int($sold->price ?? null) ?? $this->int($sold->soldPrice ?? null);
            $soldDate = $this->text($sold->date ?? null) ?? $this->text($sold->soldDate ?? null);
            $attributes['sold_price'] = $soldPrice;
            $attributes['sold_price_disclosed'] = $soldPrice !== null && strtolower((string) ($sold->price['display'] ?? $sold->soldPrice['display'] ?? 'no')) === 'yes';
            $attributes['sold_at'] = $soldDate !== null ? $this->date($soldDate) : null;
        }

        $photos = [];
        $plans = [];
        foreach ($e->images->img ?? [] as $img) {
            $url = trim((string) ($img['url'] ?? $img['file'] ?? ''));
            if ($url !== '') {
                $photos[] = $url;
            }
        }
        foreach ($e->objects->floorplan ?? [] as $plan) {
            $url = trim((string) ($plan['url'] ?? $plan['file'] ?? ''));
            if ($url !== '') {
                $plans[] = $url;
            }
        }
        $agents = [];
        foreach ($e->listingAgent ?? [] as $agent) {
            $name = $this->text($agent->name);
            if ($name !== null) {
                $agents[] = ['name' => $name, 'email' => ($email = $this->text($agent->email)) !== null ? strtolower($email) : null, 'phone' => $this->text($agent->telephone)];
            }
        }
        $street = trim(($unitNumber !== null ? $unitNumber.'/' : '').($attributes['street_number'] ?? '').' '.($attributes['street_name'] ?? ''));

        return [
            'unique_id' => mb_substr(trim((string) $e->uniqueID), 0, 64),
            'status' => $status === 'current' && strtolower((string) ($e->underOffer['value'] ?? 'no')) === 'yes' ? 'under_offer' : $status,
            'address' => trim($street.', '.$attributes['suburb_name'].' '.$attributes['state'].' '.$attributes['postcode'], ', '),
            'attributes' => $attributes,
            'photos' => $photos,
            'floor_plans' => $plans,
            'agents' => $agents,
        ];
    }

    private function propertyType(string $name, PropertyCategory $category): string
    {
        $types = array_flip(ReaxmlExporter::CATEGORIES);
        if (isset($types[$name]) && $types[$name] !== 'business') {
            return $types[$name];
        }

        return match ($category) {
            PropertyCategory::Land => 'residential_land',
            PropertyCategory::Rural => 'rural_land',
            PropertyCategory::Commercial => 'other',
            PropertyCategory::Business => 'business',
            default => 'house',
        };
    }

    /**
     * @return list<string>
     */
    private function features(SimpleXMLElement $e): array
    {
        $out = [];
        foreach (ReaxmlExporter::FEATURES as $code => [$group, $element]) {
            $value = strtolower(trim((string) ($e->{$group}->{$element} ?? '')));
            if (in_array($value, ['yes', '1', 'true'], true) || (ctype_digit($value) && (int) $value > 0)) {
                $out[] = $code;
            }
        }

        return $out;
    }

    private function weeklyRent(?SimpleXMLElement $rent): ?int
    {
        $amount = $this->int($rent);
        if ($amount === null || $rent === null) {
            return null;
        }

        return match (strtolower((string) ($rent['period'] ?? 'week'))) {
            'month', 'monthly' => (int) round($amount * 12 / 52),
            'annual', 'year', 'yearly' => (int) round($amount / 52),
            default => $amount,
        };
    }

    private function unit(string $unit): string
    {
        return match (strtolower($unit)) {
            'hectare', 'hectares' => 'ha',
            'acre', 'acres' => 'acre',
            default => 'sqm',
        };
    }

    private function text(?SimpleXMLElement $node): ?string
    {
        $value = $node === null ? '' : trim((string) $node);

        return $value === '' ? null : $value;
    }

    private function int(?SimpleXMLElement $node): ?int
    {
        $value = preg_replace('/[^0-9.]/', '', (string) $node);

        return $value === null || $value === '' ? null : (int) round((float) $value);
    }

    private function float(?SimpleXMLElement $node): ?float
    {
        $value = preg_replace('/[^0-9.]/', '', (string) $node);

        return $value === null || $value === '' ? null : (float) $value;
    }

    /** REAXML dates: 2026-12-20-10:00:00, 2026-12-20T10:00:00 or 2026-12-20. */
    private function date(string $value): ?Carbon
    {
        $value = preg_replace('/^(\d{4}-\d{2}-\d{2})-(\d{2}:\d{2}(:\d{2})?)$/', '$1 $2', trim($value)) ?? $value;
        try {
            return Carbon::parse($value, 'Australia/Sydney');
        } catch (\Throwable) {
            return null;
        }
    }
}
