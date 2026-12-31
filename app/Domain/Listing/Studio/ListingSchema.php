<?php

namespace App\Domain\Listing\Studio;

use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use Illuminate\Validation\Rule;

/**
 * The one listing form. Which sections and fields apply depends on the property type (and so
 * the category) and whether it is for sale or rent. The front end renders whatever this
 * returns, so every category uses the same form.
 */
class ListingSchema
{
    /** @var array<string, array<string, string>> property types by category, with labels */
    public const TYPES = [
        'residential' => [
            'house' => 'House', 'unit' => 'Unit', 'apartment' => 'Apartment', 'townhouse' => 'Townhouse',
            'villa' => 'Villa', 'duplex_semi_detached' => 'Duplex or semi-detached', 'terrace' => 'Terrace',
            'studio' => 'Studio', 'flat' => 'Flat', 'acreage_semi_rural' => 'Acreage or semi-rural',
            'block_of_units' => 'Block of units', 'retirement' => 'Retirement living', 'serviced_apartment' => 'Serviced apartment',
        ],
        'land' => ['residential_land' => 'Residential land'],
        'rural' => [
            'rural_land' => 'Rural land', 'farm' => 'Farm', 'cropping' => 'Cropping', 'dairy' => 'Dairy',
            'livestock' => 'Livestock', 'horticulture' => 'Horticulture',
        ],
        'commercial' => [
            'retail' => 'Retail', 'office' => 'Office', 'industrial_warehouse' => 'Industrial or warehouse',
            'hotel_leisure' => 'Hotel or leisure', 'medical_consulting' => 'Medical or consulting', 'showroom' => 'Showroom',
            'other' => 'Other commercial',
        ],
        'business' => ['business' => 'Business'],
    ];

    public const PRICE_MODES = [
        'exact' => 'Show a price',
        'range' => 'Show a price range',
        'offers_over' => 'Offers over',
        'hidden' => 'Hide the price ("Contact seller")',
    ];

    public const TURNOVER = [
        'under_250k' => 'Under $250,000', '250k_1m' => '$250,000 to $1 million', '1m_5m' => '$1 million to $5 million', 'over_5m' => 'Over $5 million',
    ];

    public static function categoryFor(string $propertyType): PropertyCategory
    {
        foreach (self::TYPES as $category => $types) {
            if (array_key_exists($propertyType, $types)) {
                return PropertyCategory::from($category);
            }
        }

        return PropertyCategory::Residential;
    }

    /**
     * Sections of the form, each with its fields (key, label, type and optional options, groups,
     * help, suffix and required).
     *
     * @return list<array{key: string, title: string, fields: list<array<string, mixed>>}>
     */
    public function sections(Listing $listing): array
    {
        $category = $listing->category;
        $rental = $listing->listing_type === ListingType::Rental;
        $home = in_array($category, [PropertyCategory::Residential, PropertyCategory::Rural, PropertyCategory::HolidayRental], true);

        $sections = [[
            'key' => 'property',
            'title' => 'Property',
            'fields' => array_values(array_filter([
                ['key' => 'property_type', 'label' => 'Property type', 'type' => 'select', 'groups' => self::TYPES, 'required' => true],
                // The street address (Sprint 26.1): it only came from the estimate, so a suburb-only
                // estimate left no way to add it. The suburb itself comes from the estimate.
                ['key' => 'unit_number', 'label' => 'Unit or apartment (if any)', 'type' => 'text'],
                ['key' => 'street_number', 'label' => 'Street number', 'type' => 'text', 'required' => true],
                ['key' => 'street_name', 'label' => 'Street name', 'type' => 'text', 'required' => true, 'help' => 'For example: Gull Street. Buyers see it only if you tick the box below.'],
                ['key' => 'display_street_address', 'label' => 'Show the street address to buyers', 'type' => 'checkbox', 'help' => 'Untick to show only the suburb until a buyer enquires.'],
                $listing->seller_id !== null ? ['key' => 'show_seller_phone', 'label' => 'Show my phone number on the listing page', 'type' => 'checkbox', 'help' => 'Off by default: buyers enquire through the page and you reply by email.'] : null,
                $home ? ['key' => 'bedrooms', 'label' => 'Bedrooms', 'type' => 'number', 'required' => $category === PropertyCategory::Residential] : null,
                $home ? ['key' => 'bathrooms', 'label' => 'Bathrooms', 'type' => 'number', 'required' => $category === PropertyCategory::Residential] : null,
                $home ? ['key' => 'ensuites', 'label' => 'Ensuites', 'type' => 'number'] : null,
                $home ? ['key' => 'toilets', 'label' => 'Toilets', 'type' => 'number'] : null,
                $category !== PropertyCategory::Land ? ['key' => 'car_spaces', 'label' => 'Car spaces', 'type' => 'number'] : null,
                $home ? ['key' => 'garages', 'label' => 'Garages', 'type' => 'number'] : null,
                $home ? ['key' => 'carports', 'label' => 'Carports', 'type' => 'number'] : null,
                ['key' => 'land_area', 'label' => 'Land size', 'type' => 'decimal', 'suffix' => 'land_area_unit', 'required' => in_array($category, [PropertyCategory::Land, PropertyCategory::Rural], true)],
                ['key' => 'land_area_unit', 'label' => 'Land size unit', 'type' => 'select', 'options' => ['sqm' => 'm²', 'ha' => 'hectares', 'acre' => 'acres']],
                $category !== PropertyCategory::Land ? ['key' => 'building_area', 'label' => 'Floor area', 'type' => 'decimal', 'help' => 'Internal living or floor area in m².'] : null,
                in_array($category, [PropertyCategory::Land, PropertyCategory::Rural, PropertyCategory::Commercial], true) ? ['key' => 'zoning', 'label' => 'Zoning', 'type' => 'text', 'help' => 'As shown on the council planning certificate, for example R2 or B4.'] : null,
                $home || $category === PropertyCategory::Commercial ? ['key' => 'year_built', 'label' => 'Year built', 'type' => 'number'] : null,
                $home ? ['key' => 'new_dwelling', 'label' => 'Brand new: never lived in', 'type' => 'checkbox', 'help' => 'Foreign buyers can generally buy only new homes and land. Overseas portals get new homes by default.'] : null,
                $category === PropertyCategory::Residential ? ['key' => 'energy_rating', 'label' => 'Energy rating (stars)', 'type' => 'decimal', 'help' => 'Required on ads in the ACT.'] : null,
            ])),
        ]];

        if ($category === PropertyCategory::Commercial) {
            $sections[] = ['key' => 'lease', 'title' => 'Lease', 'fields' => [
                ['key' => 'lease_details.tenanted', 'label' => 'Sold with a tenant in place', 'type' => 'checkbox'],
                ['key' => 'lease_details.annual_rent', 'label' => 'Current rent per year ($)', 'type' => 'money'],
                ['key' => 'lease_details.lease_end', 'label' => 'Lease ends', 'type' => 'date'],
            ]];
        }

        if ($category === PropertyCategory::Business) {
            $sections[] = ['key' => 'business', 'title' => 'Business', 'fields' => [
                ['key' => 'business_details.business_type', 'label' => 'Type of business', 'type' => 'text', 'required' => true, 'help' => 'For example: café, gym franchise, plumbing service.'],
                ['key' => 'business_details.years_trading', 'label' => 'Years trading', 'type' => 'number'],
                ['key' => 'business_details.turnover', 'label' => 'Yearly turnover', 'type' => 'select', 'options' => self::TURNOVER],
                ['key' => 'business_details.staff', 'label' => 'Staff', 'type' => 'number'],
                ['key' => 'business_details.includes_freehold', 'label' => 'Includes the freehold property', 'type' => 'checkbox'],
            ]];
        }

        if ($category !== PropertyCategory::Business && $category !== PropertyCategory::Land) {
            $sections[] = ['key' => 'features', 'title' => 'Features', 'fields' => [
                [
                    'key' => 'features', 'label' => 'What the property has', 'type' => 'features', 'groups' => (array) config('listing.features'),
                    // Sprint 71.1: socialrealestate.ai's headings, and what each accessibility item means.
                    'group_labels' => (array) config('listing.feature_groups'), 'meanings' => (array) config('listing.accessibility_meanings'),
                ],
                [
                    'key' => 'accessibility_details', 'label' => 'Accessibility details (optional)', 'type' => 'textarea',
                    'help' => 'Anything else that helps someone with a disability decide, such as door widths or the ramp\'s slope. Shown under Accessibility on your listing.',
                ],
            ]];
        }

        $sections[] = ['key' => 'price', 'title' => $rental ? 'Rent' : 'Price and sale method', 'fields' => $rental ? [
            ['key' => 'rent_per_week', 'label' => 'Rent per week ($)', 'type' => 'money', 'required' => true],
            ['key' => 'bond', 'label' => 'Bond ($)', 'type' => 'money'],
            ['key' => 'available_from', 'label' => 'Available from', 'type' => 'date'],
        ] : array_values(array_filter([
            ['key' => 'sale_method', 'label' => 'How you are selling', 'type' => 'select', 'options' => self::saleMethods(), 'required' => true],
            $listing->sale_method === SaleMethod::Auction ? ['key' => 'auction_at', 'label' => 'Auction date and time', 'type' => 'datetime'] : null,
            ['key' => 'price_mode', 'label' => 'How buyers see the price', 'type' => 'select', 'options' => self::PRICE_MODES, 'required' => true],
            ['key' => 'price_min', 'label' => $listing->price_mode === 'range' ? 'From ($)' : 'Price ($)', 'type' => 'money', 'required' => true, 'help' => $listing->price_mode === 'hidden' ? 'Not shown to buyers; used so the listing appears in price searches.' : null],
            $listing->price_mode === 'range' ? ['key' => 'price_max', 'label' => 'To ($)', 'type' => 'money', 'required' => true] : null,
            // Sprint 68.1 (owner): the repayments guide can be turned off for a listing.
            ['key' => 'show_repayments', 'label' => 'Show the repayments guide on the listing page', 'type' => 'checkbox', 'help' => 'Buyers see your price and enter their own deposit, interest rate and loan term to get a guide to monthly repayments. On unless you untick it.'],
        ]))];

        $sections[] = ['key' => 'words', 'title' => 'Headline and description', 'fields' => [
            ['key' => 'headline', 'label' => 'Headline', 'type' => 'text', 'required' => true, 'help' => 'Up to 80 characters, so it fits every portal.'],
            ['key' => 'description', 'label' => 'Description', 'type' => 'textarea', 'required' => true],
        ]];

        // Drop empty help text so the front end gets a clean shape.
        $clean = [];
        foreach ($sections as $section) {
            $fields = [];
            foreach ($section['fields'] as $f) {
                $fields[] = array_filter($f, fn ($value) => $value !== null);
            }
            $clean[] = ['key' => $section['key'], 'title' => $section['title'], 'fields' => $fields];
        }

        return $clean;
    }

    /**
     * Field keys the form accepts for this listing.
     *
     * @return list<string>
     */
    public function keys(Listing $listing): array
    {
        $keys = [];
        foreach ($this->sections($listing) as $section) {
            foreach ($section['fields'] as $field) {
                $keys[] = (string) $field['key'];
            }
        }

        // Always accepted: changing these can change the form itself.
        return array_values(array_unique([...$keys, 'property_type', 'sale_method', 'price_mode', 'price_max', 'auction_at']));
    }

    /**
     * Validation rules for every key (whether a value is required is checked at submission, not on autosave).
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $types = array_merge(...array_values(array_map('array_keys', self::TYPES)));
        $count = ['nullable', 'integer', 'min:0', 'max:99'];
        $money = ['nullable', 'integer', 'min:0', 'max:1000000000'];
        $area = ['nullable', 'numeric', 'min:0', 'max:9999999999'];
        $features = array_merge(...array_values(array_map('array_keys', (array) config('listing.features'))));

        return [
            'property_type' => ['sometimes', 'required', Rule::in($types)],
            'unit_number' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\/\- ]+$/'],
            'street_number' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\/\- ]+$/'],
            'street_name' => ['nullable', 'string', 'max:120', 'regex:/^[\pL\pN\'\.\- ]+$/u'],
            'display_street_address' => ['boolean'],
            'show_seller_phone' => ['boolean'],
            'show_repayments' => ['boolean'],
            'bedrooms' => $count, 'bathrooms' => $count, 'ensuites' => $count, 'toilets' => $count,
            'car_spaces' => $count, 'garages' => $count, 'carports' => $count,
            'land_area' => $area,
            'land_area_unit' => ['nullable', Rule::in(['sqm', 'ha', 'acre'])],
            'building_area' => $area,
            'zoning' => ['nullable', 'string', 'max:60'],
            'year_built' => ['nullable', 'integer', 'min:1788', 'max:'.(now()->year + 2)],
            'new_dwelling' => ['boolean'], // Sprint 18.5
            'energy_rating' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'lease_details.tenanted' => ['boolean'],
            'lease_details.annual_rent' => $money,
            'lease_details.lease_end' => ['nullable', 'date'],
            'business_details.business_type' => ['nullable', 'string', 'max:80'],
            'business_details.years_trading' => ['nullable', 'integer', 'min:0', 'max:200'],
            'business_details.turnover' => ['nullable', Rule::in(array_keys(self::TURNOVER))],
            'business_details.staff' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'business_details.includes_freehold' => ['boolean'],
            'features' => ['nullable', 'array', 'max:60'],
            'features.*' => ['string', Rule::in($features)],
            'accessibility_details' => ['nullable', 'string', 'max:1000'],
            'sale_method' => ['nullable', Rule::enum(SaleMethod::class)],
            'auction_at' => ['nullable', 'date', 'after:now'],
            'price_mode' => ['nullable', Rule::in(array_keys(self::PRICE_MODES))],
            'price_min' => $money,
            'price_max' => $money,
            'rent_per_week' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'bond' => $money,
            'available_from' => ['nullable', 'date'],
            'headline' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:6000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function saleMethods(): array
    {
        $methods = [];
        foreach (SaleMethod::cases() as $method) {
            if ($method !== SaleMethod::OffersOver) { // "offers over" is a way of showing the price
                $methods[$method->value] = $method->label();
            }
        }

        return $methods;
    }
}
