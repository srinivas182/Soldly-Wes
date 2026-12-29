<?php

namespace App\Domain\Developer;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Api\ApiScopes;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Contact\Models\Contact;
use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\Outbox;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Each app's sandbox (Sprint 13.1): a made-up agency with about 40 listings in every category
 * and status, contacts, enquiries, inspections, bookings and sold results. Nothing is real, and
 * sandbox events reach only the app's webhooks (Outbox::SANDBOX_CONSUMERS).
 */
class Sandbox
{
    /** The events a developer can make happen. */
    public const EVENTS = [
        'listing.published' => 'A new listing goes live',
        'listing.price_changed' => 'A listing’s price changes',
        'listing.under_offer' => 'A listing goes under offer',
        'listing.sold' => 'A listing sells',
        'listing.withdrawn' => 'A listing is withdrawn',
    ];

    /** Events for enquiries and inspections, sent once API v2's webhooks carry them (Sprint 13.2). */
    public const V2_EVENTS = [
        'enquiry.received' => 'A buyer sends an enquiry',
        'inspection.scheduled' => 'An open home is added',
        'inspection.booked' => 'Someone books an inspection',
    ];

    private const SUBURBS = [
        ['Paddington', 'QLD', '4064', -27.4600, 152.9990], ['New Farm', 'QLD', '4005', -27.4670, 153.0500],
        ['Manly', 'NSW', '2095', -33.7970, 151.2880], ['Newtown', 'NSW', '2042', -33.8980, 151.1790],
        ['Fitzroy', 'VIC', '3065', -37.7980, 144.9780], ['Brunswick', 'VIC', '3056', -37.7670, 144.9620],
        ['Norwood', 'SA', '5067', -34.9210, 138.6300], ['Fremantle', 'WA', '6160', -32.0560, 115.7470],
    ];

    private const STREETS = ['Sample', 'Example', 'Demo', 'Testing', 'Sandbox', 'Placeholder', 'Mock', 'Trial'];

    private const NAMES = ['Alex Example', 'Bea Sample', 'Cam Tester', 'Dee Demo', 'Eli Placeholder', 'Fay Mock', 'Gus Trial', 'Hana Sandbox'];

    public function __construct(private readonly DeveloperApps $apps) {}

    /**
     * @return array<string, string>
     */
    public static function events(): array
    {
        return [...self::EVENTS, ...self::V2_EVENTS];
    }

    /** The app's sandbox agency and its client, made the first time they are needed. */
    public function ensure(DeveloperApp $app): ApiClient
    {
        $row = DB::table('sandbox_agencies')->where('developer_app_id', $app->id)->first();
        if ($row === null) {
            $agency = DB::transaction(function () use ($app): Agency {
                $agency = Agency::query()->create([
                    'slug' => 'sandbox-'.Str::lower(Str::random(12)),
                    'name' => 'Sandbox Realty ('.$app->name.')',
                    'legal_name' => 'Sandbox Realty Pty Ltd',
                    'licence_number' => 'SANDBOX-'.$app->id,
                    'licence_state' => 'QLD',
                    'email' => 'sandbox-'.$app->id.'@sandbox.soldly.test',
                    'phone' => '07 5550 0000',
                    'status' => AgencyStatus::Active,
                ]);
                $agency->forceFill(['is_sandbox' => true])->save(); // no private selling for agencies (Sprint 69.4)
                DB::table('sandbox_agencies')->insert(['developer_app_id' => $app->id, 'agency_id' => $agency->id, 'reset_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

                return $agency;
            });
            $this->fill($agency);
        } else {
            $agency = Agency::query()->findOrFail((int) $row->agency_id);
        }

        return $this->client($app, $agency);
    }

    public function agency(DeveloperApp $app): ?Agency
    {
        $id = DB::table('sandbox_agencies')->where('developer_app_id', $app->id)->value('agency_id');

        return $id !== null ? Agency::query()->whereKey((int) $id)->first() : null;
    }

    /** Back to the sample data: everything the developer changed or made is removed. */
    public function reset(DeveloperApp $app): void
    {
        $agency = $this->agency($app);
        if ($agency === null) {
            $this->ensure($app);

            return;
        }
        DB::transaction(function () use ($agency, $app): void {
            $listingIds = Listing::acrossAgencies()->withTrashed()->where('agency_id', $agency->id)->pluck('id');
            DB::table('inspection_bookings')->whereIn('inspection_id', DB::table('inspections')->whereIn('listing_id', $listingIds)->select('id'))->delete();
            DB::table('inspections')->whereIn('listing_id', $listingIds)->delete();
            Enquiry::acrossAgencies()->where('agency_id', $agency->id)->delete();
            DB::table('contact_consents')->whereIn('contact_id', DB::table('contacts')->where('agency_id', $agency->id)->select('id'))->delete();
            DB::table('contacts')->where('agency_id', $agency->id)->delete();
            DB::table('outbox_deliveries')->whereIn('outbox_event_id', DB::table('outbox_events')->where('agency_id', $agency->id)->select('id'))->delete();
            DB::table('outbox_events')->where('agency_id', $agency->id)->delete();
            DB::table('listings')->whereIn('id', $listingIds)->delete();
            DB::table('sandbox_agencies')->where('developer_app_id', $app->id)->update(['reset_at' => now(), 'updated_at' => now()]);
        });
        $this->fill($agency);
    }

    /**
     * Make an event happen in the sandbox; the change writes the same outbox event as the real
     * thing, so the app's webhooks receive it within seconds.
     *
     * @return string what happened, in plain words
     *
     * @throws ValidationException
     */
    public function simulate(DeveloperApp $app, string $event): string
    {
        $this->ensure($app);
        $agency = $this->agency($app);
        if ($agency === null || ! isset(self::events()[$event])) {
            throw ValidationException::withMessages(['event' => 'Choose an event.']);
        }
        $listings = Listing::acrossAgencies()->where('agency_id', $agency->id);
        $pick = fn (array $statuses) => (clone $listings)->whereIn('status', $statuses)->where('listing_type', ListingType::Sale->value)->inRandomOrder()->first()
            ?? throw ValidationException::withMessages(['event' => 'There are no sandbox listings left for that. Reset the sandbox.']);

        switch ($event) {
            case 'listing.published':
                $l = $pick([ListingStatus::Draft->value, ListingStatus::OffMarket->value]);
                $l->forceFill(['status' => ListingStatus::Active, 'listed_at' => now()])->save();

                return "{$l->displayAddress()} is now live.";
            case 'listing.price_changed':
                $l = $pick([ListingStatus::Active->value]);
                $min = (int) round(((int) $l->price_min ?: 800000) * 0.95, -3);
                $l->forceFill(['price_min' => $min, 'price_max' => $min + 50000, 'price_display' => '$'.number_format($min).' - $'.number_format($min + 50000)])->save();

                return "{$l->displayAddress()} now shows {$l->price_display}.";
            case 'listing.under_offer':
                $l = $pick([ListingStatus::Active->value]);
                $l->forceFill(['status' => ListingStatus::UnderOffer])->save();

                return "{$l->displayAddress()} is under offer.";
            case 'listing.sold':
                $l = $pick([ListingStatus::Active->value, ListingStatus::UnderOffer->value]);
                $l->forceFill(['status' => ListingStatus::Sold, 'sold_at' => now(), 'sold_price' => (int) ($l->price_min ?? 900000), 'sold_price_disclosed' => true])->save();

                return "{$l->displayAddress()} sold for \$".number_format((int) $l->sold_price).'.';
            case 'listing.withdrawn':
                $l = $pick([ListingStatus::Active->value]);
                $l->forceFill(['status' => ListingStatus::Withdrawn])->save();

                return "{$l->displayAddress()} was withdrawn.";
            case 'enquiry.received':
                $l = $pick([ListingStatus::Active->value]);
                $e = $this->enquiry($l, self::NAMES[array_rand(self::NAMES)], 'Is this still available, and when is the next open home?', now());
                app(Outbox::class)->record('enquiry', $e->id, 'enquiry.received', ['listing_id' => $l->id], $agency->id);

                return "A new enquiry arrived for {$l->displayAddress()}.";
            case 'inspection.scheduled':
                $l = $pick([ListingStatus::Active->value]);
                $i = $this->inspection($l, now()->addDays(3)->setTime(10, 0));
                app(Outbox::class)->record('inspection', $i->id, 'inspection.scheduled', ['listing_id' => $l->id], $agency->id);

                return "An open home was added for {$l->displayAddress()}.";
            default: // inspection.booked
                $i = Inspection::query()->whereIn('listing_id', (clone $listings)->where('status', ListingStatus::Active->value)->select('id'))->where('starts_at', '>', now())->whereNull('cancelled_at')->inRandomOrder()->first()
                    ?? throw ValidationException::withMessages(['event' => 'Add an open home first.']);
                $b = $this->booking($i, $this->contact($agency, self::NAMES[array_rand(self::NAMES)].' '.Str::random(3)));
                app(Outbox::class)->record('inspection_booking', $b->id, 'inspection.booked', ['inspection_id' => $i->id], $agency->id);

                return 'Someone booked an inspection.';
        }
    }

    private function client(DeveloperApp $app, Agency $agency): ApiClient
    {
        /** @var ApiClient $client */
        $client = ApiClient::query()->firstOrNew(['agency_id' => $agency->id, 'developer_app_id' => $app->id]);
        $client->fill(['name' => $app->name, 'scopes' => array_keys(ApiScopes::LABELS), 'status' => 'active', 'api_version' => 'v2']);
        if (! $client->exists) {
            $client->fill(['client_id' => 'sbx_'.Str::lower(Str::random(24)), 'secret_hash' => Hash::make(Str::random(40))]);
            $client->forceFill(['granted_at' => now()]);
        }
        $client->save();
        $this->apps->syncWebhooks($app);

        return $client;
    }

    /** About 40 listings in every category and status, with the people and events around them. */
    private function fill(Agency $agency): void
    {
        $plan = [
            [ListingStatus::Active, 16], [ListingStatus::UnderOffer, 4], [ListingStatus::Sold, 8], [ListingStatus::Leased, 2],
            [ListingStatus::Draft, 3], [ListingStatus::OffMarket, 3], [ListingStatus::Withdrawn, 4],
        ];
        $kinds = [
            [PropertyCategory::Residential, 'house', ListingType::Sale], [PropertyCategory::Residential, 'apartment', ListingType::Sale],
            [PropertyCategory::Residential, 'townhouse', ListingType::Sale], [PropertyCategory::Land, 'residential_land', ListingType::Sale],
            [PropertyCategory::Rural, 'rural_land', ListingType::Sale], [PropertyCategory::Commercial, 'office', ListingType::Sale],
            [PropertyCategory::Residential, 'apartment', ListingType::Rental],
        ];
        $n = 0;
        $contacts = [];
        foreach (self::NAMES as $name) {
            $contacts[] = $this->contact($agency, $name);
        }
        foreach ($plan as [$status, $count]) {
            for ($i = 0; $i < $count; $i++, $n++) {
                [$category, $type, $listingType] = $kinds[$n % count($kinds)];
                if ($status === ListingStatus::Leased) {
                    [$category, $type, $listingType] = [PropertyCategory::Residential, 'apartment', ListingType::Rental];
                } elseif ($status === ListingStatus::Sold && $listingType === ListingType::Rental) {
                    [$category, $type, $listingType] = [PropertyCategory::Residential, 'house', ListingType::Sale];
                }
                $listing = $this->listing($agency, $n, $status, $category, $type, $listingType);
                if ($status === ListingStatus::Active) {
                    $this->inspection($listing, now()->addDays(2 + $n % 5)->setTime(10 + $n % 4, 0));
                    $this->enquiry($listing, self::NAMES[$n % count(self::NAMES)], 'Could you send the contract and strata report?', now()->subHours(2 + $n));
                    if ($n % 3 === 0) {
                        $inspection = Inspection::query()->where('listing_id', $listing->id)->first();
                        if ($inspection !== null) {
                            $this->booking($inspection, $contacts[$n % count($contacts)]);
                        }
                    }
                }
            }
        }
    }

    private function listing(Agency $agency, int $n, ListingStatus $status, PropertyCategory $category, string $type, ListingType $listingType): Listing
    {
        [$suburb, $state, $postcode, $lat, $lng] = self::SUBURBS[$n % count(self::SUBURBS)];
        $min = $listingType === ListingType::Rental ? null : (55 + ($n * 7) % 120) * 10000;
        $beds = $category === PropertyCategory::Residential ? 1 + $n % 5 : null;
        $listing = new Listing;
        $listing->forceFill([
            'agency_id' => $agency->id, 'is_sandbox' => true, 'listing_type' => $listingType, 'category' => $category, 'property_type' => $type,
            'sale_method' => $listingType === ListingType::Sale ? ($n % 4 === 0 ? SaleMethod::Auction : SaleMethod::PrivateTreaty) : null,
            'street_number' => (string) (1 + $n), 'street_name' => self::STREETS[$n % count(self::STREETS)].' Street',
            'suburb_name' => $suburb, 'state' => $state, 'postcode' => $postcode,
            'latitude' => (string) ($lat + ($n % 7) / 1000), 'longitude' => (string) ($lng + ($n % 5) / 1000), 'display_street_address' => $n % 6 !== 0,
            'headline' => 'Sandbox '.str_replace('_', ' ', $type).' '.($n + 1).' in '.$suburb,
            'description' => 'Sample listing in the '.Brand::name().' developer sandbox. Not a real property.',
            'price_min' => $min, 'price_max' => $min !== null ? $min + 50000 : null, 'rent_per_week' => $listingType === ListingType::Rental ? 450 + $n * 10 : null,
            'price_display' => $min !== null ? '$'.number_format($min).' - $'.number_format($min + 50000) : '$'.(450 + $n * 10).' per week',
            'bedrooms' => $beds, 'bathrooms' => $beds !== null ? max(1, intdiv($beds, 2)) : null, 'car_spaces' => $beds !== null ? $n % 3 : null,
            'land_area' => (string) (300 + $n * 25), 'land_area_unit' => 'sqm',
            'status' => $status,
            'listed_at' => $status === ListingStatus::Draft ? null : now()->subDays(10 + $n),
            'sold_at' => in_array($status, [ListingStatus::Sold, ListingStatus::Leased], true) ? now()->subDays($n) : null,
            'sold_price' => $status === ListingStatus::Sold ? ($min ?? 0) + 20000 : null,
            'sold_price_disclosed' => $status === ListingStatus::Sold && $n % 2 === 0,
        ]);
        $listing->save();

        return $listing;
    }

    private function contact(Agency $agency, string $name): Contact
    {
        $email = Str::slug($name, '.').'@example.com';

        return Contact::query()->withoutGlobalScopes()->firstOrCreate(['agency_id' => $agency->id, 'email' => $email], ['name' => $name, 'mobile' => '+61400000'.str_pad((string) (crc32($name) % 1000), 3, '0'), 'kind' => 'buyer', 'source' => 'sandbox']);
    }

    private function enquiry(Listing $listing, string $name, string $message, Carbon $at): Enquiry
    {
        return Enquiry::acrossAgencies()->create([
            'listing_id' => $listing->id, 'agency_id' => $listing->agency_id, 'source' => EnquirySource::SoldSolo, 'status' => EnquiryStatus::New,
            'name' => $name, 'email' => Str::slug($name, '.').'@example.com', 'phone' => '0400 000 000', 'message' => $message, 'received_at' => $at,
        ]);
    }

    private function inspection(Listing $listing, Carbon $at): Inspection
    {
        return Inspection::query()->create(['listing_id' => $listing->id, 'type' => 'open_home', 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30)]);
    }

    private function booking(Inspection $inspection, Contact $contact): InspectionBooking
    {
        return InspectionBooking::query()->firstOrCreate(['inspection_id' => $inspection->id, 'contact_id' => $contact->id], ['status' => 'booked', 'source' => 'web', 'people' => 1, 'token' => Str::lower(Str::random(40))]);
    }
}
