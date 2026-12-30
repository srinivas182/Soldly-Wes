<?php

namespace Database\Seeders;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Models\Office;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Valuation\Models\SuburbMedian;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Sample data matching the approved mockups: the Northbank Property agency, its team,
 * private sellers, a buyer, listings, inspections, enquiries and portal statuses.
 *
 * Everyone signs in with the password "password". Run: php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    /**
     * The made-up demo suburbs, all in Queensland. Other seeders find them by name, postcode and state, because a
     * site with the full Australian suburb list has other places with the same names (Seaview VIC, Parkside SA).
     */
    public const SUBURBS = ['Seaview' => '4561', 'Northbank' => '4560', 'Hillcrest' => '4562', 'Parkside' => '4563', 'Bayview' => '4564'];

    public function run(): void
    {
        $this->call([PortalSeeder::class, AgencyPlanSeeder::class]);

        $suburbs = $this->suburbs();
        $agency = Agency::query()->updateOrCreate(['slug' => 'northbank-property'], [
            'name' => 'Northbank Property',
            'legal_name' => 'Northbank Property Pty Ltd',
            'licence_number' => 'DEMO-0001',
            'licence_state' => 'QLD',
            'email' => 'hello@northbank.soldly.test',
            'phone' => '07 5555 0100',
            'status' => AgencyStatus::Active,
        ]);
        $agency->forceFill(['licence_verified_at' => $agency->licence_verified_at ?? now(), 'private_selling_enabled' => true])->save(); // the demo agency sells packages (Sprint 30.2)

        // Consistent with what the demo shows (Sprint 23.3, AO-08): a Pro free trial, and the portals
        // the listings are live on are connected. The full demo world adds a card later.
        if (($plan = AgencyPlan::query()->where('slug', 'pro')->first()) !== null) {
            AgencySubscription::query()->firstOrCreate(['agency_id' => $agency->id], [
                'agency_plan_id' => $plan->id, 'interval' => 'month', 'status' => SubscriptionStatus::Trialing, 'trial_ends_at' => now()->addDays(14),
            ]);
        }
        foreach (Portal::query()->whereIn('key', ['rea', 'domain', 'homely'])->get() as $portal) {
            AgencyPortalAccount::acrossAgencies()->firstOrCreate(['agency_id' => $agency->id, 'portal_id' => $portal->id], [
                'portal_agency_id' => 'NBK'.$portal->id, 'status' => 'connected', 'connected_at' => now()->subMonths(6), 'last_synced_at' => now()->subMinutes(12),
            ]);
        }

        Storefront::query()->updateOrCreate(['agency_id' => $agency->id], [
            'name' => 'Northbank Property', // agencies don't sell private sales (Sprint 69.4)
            'slug' => 'northbank',
            'tagline' => 'Local agents who know Seaview.',
            'primary_color' => '#1E3A5F',
        ]);

        $office = Office::query()->updateOrCreate(
            ['agency_id' => $agency->id, 'name' => 'Northbank'],
            ['street_address' => '1 River Street', 'suburb_id' => $suburbs['Northbank']->id, 'phone' => '07 5555 0100', 'is_head_office' => true],
        );

        $team = [
            ['Jess Morgan', 'jess@northbank.soldly.test', AgencyRole::Principal, 'Principal'],
            ['Olivia Chen', 'olivia@northbank.soldly.test', AgencyRole::Admin, 'Office manager'], // Sprint 48.8: the agency admin role
            ['Sam Reid', 'sam@northbank.soldly.test', AgencyRole::Agent, 'Sales agent'],
            ['Aisha Patel', 'aisha@northbank.soldly.test', AgencyRole::Agent, 'Sales agent'],
            ['Tom Lee', 'tom@northbank.soldly.test', AgencyRole::Assistant, 'Sales associate'],
        ];

        foreach ($team as [$name, $email, $role, $title]) {
            $user = $this->user($name, $email);
            $user->memberships()->updateOrCreate(['agency_id' => $agency->id], ['role' => $role, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
            AgentProfile::query()->updateOrCreate(
                ['agency_id' => $agency->id, 'user_id' => $user->id],
                ['office_id' => $office->id, 'slug' => Str::slug($name), 'title' => $title, 'licence_state' => 'QLD'],
            );
        }

        $sam = User::query()->where('email', 'sam@northbank.soldly.test')->firstOrFail();
        $sellers = $this->user('Kate Wilson', 'kate@seller.soldly.test');
        $ridgeSeller = $this->user('Raj Menon', 'raj@seller.soldly.test');
        $harbourSeller = $this->user('Grace Ho', 'grace@seller.soldly.test');
        $buyer = $this->user('Mia Lopez', 'mia@buyer.soldly.test');

        $elm = $this->listing('demo-elm-court', [
            'agency_id' => $agency->id, 'seller_id' => $sellers->id, 'street_number' => '7', 'street_name' => 'Elm Court',
            'suburb' => $suburbs['Seaview'], 'price_display' => '$1.15m - $1.25m', 'price_min' => 1150000, 'price_max' => 1250000,
            'bedrooms' => 4, 'bathrooms' => 2, 'car_spaces' => 2, 'land_area' => '680', 'features' => ['pool', 'solar_panels', 'air_conditioning'],
            'headline' => 'North-facing family home with pool, minutes to the beach',
        ], ListingStatus::UnderOffer);

        // Private selling is with HQ only (Sprint 69.4), so Raj sells privately on Soldly Homes, not through Northbank.
        $ridge = $this->listing('demo-ridge-street', [
            'agency_id' => null, 'seller_id' => $ridgeSeller->id, 'street_number' => '14', 'street_name' => 'Ridge Street',
            'suburb' => $suburbs['Hillcrest'], 'sale_method' => SaleMethod::OffersOver, 'price_display' => 'Offers over $990,000',
            'price_min' => 990000, 'price_max' => 1050000, 'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1, 'land_area' => '540',
            'headline' => 'Renovated Hillcrest home, walk to school and shops',
        ], ListingStatus::Active);

        $bay = $this->listing('demo-bay-road', [
            'agency_id' => $agency->id, 'lead_agent_id' => $sam->id, 'office_id' => $office->id, 'unit_number' => '3',
            'street_number' => '22', 'street_name' => 'Bay Road', 'suburb' => $suburbs['Northbank'], 'property_type' => 'apartment',
            'price_display' => '$845,000', 'price_min' => 845000, 'price_max' => 845000, 'bedrooms' => 2, 'bathrooms' => 2, 'car_spaces' => 1,
            'headline' => 'River-view apartment in the heart of Northbank',
        ], ListingStatus::Active);

        $this->listing('demo-harbour-road', [
            'agency_id' => $agency->id, 'seller_id' => $harbourSeller->id, 'street_number' => '88', 'street_name' => 'Harbour Road',
            'suburb' => $suburbs['Bayview'], 'price_display' => '$1.05m - $1.15m', 'price_min' => 1050000, 'price_max' => 1150000,
            'bedrooms' => 4, 'bathrooms' => 2, 'car_spaces' => 2, 'headline' => 'Elevated Bayview home with water glimpses',
        ], ListingStatus::Active);

        $this->listing('demo-wattle-avenue', [
            'agency_id' => $agency->id, 'lead_agent_id' => $sam->id, 'street_number' => '5', 'street_name' => 'Wattle Avenue',
            'suburb' => $suburbs['Parkside'], 'price_display' => 'Contact agent', 'bedrooms' => 3, 'bathrooms' => 1, 'car_spaces' => 1,
        ], ListingStatus::Draft);

        $this->portalStatuses($elm, ['rea' => PortalListingStatus::Live, 'domain' => PortalListingStatus::Live, 'homely' => PortalListingStatus::Live]);
        $this->portalStatuses($bay, ['rea' => PortalListingStatus::Live, 'domain' => PortalListingStatus::Rejected, 'homely' => PortalListingStatus::Live]);
        $this->portalStatuses($ridge, ['rea' => PortalListingStatus::Sending, 'domain' => PortalListingStatus::Sending]);
        ListingPortalState::query()
            ->where('listing_id', $bay->id)
            ->whereHas('portal', fn ($q) => $q->where('key', 'domain'))
            ->update(['last_error' => 'Floor plan is a PDF. Domain needs JPG or PNG.']);

        $saturday = now('Australia/Brisbane')->next('Saturday')->setTime(10, 0)->utc(); // 10am in Queensland, where the demo homes are
        $elm->inspections()->firstOrCreate(['starts_at' => $saturday], ['type' => InspectionType::OpenHome, 'ends_at' => $saturday->copy()->addMinutes(30)]);
        $ridge->inspections()->firstOrCreate(['starts_at' => $saturday->copy()->addHours(1)->addMinutes(30)], ['type' => InspectionType::OpenHome, 'ends_at' => $saturday->copy()->addHours(2)]);

        $this->enquiry($elm, 'Mia Lopez', 'mia@buyer.soldly.test', EnquirySource::WhatsApp, 'Is the solar system owned or leased? We would like a second look Saturday.', $buyer->id, $sam->id);
        $this->enquiry($bay, 'Raj Kumar', 'raj.kumar@example.com', EnquirySource::RealEstateComAu, 'What are the strata fees per quarter?', null, $sam->id);
        $this->enquiry($ridge, 'Emma Brown', 'emma.brown@example.com', EnquirySource::Domain, 'Can I get the contract of sale?', null, null);
    }

    /**
     * @return array<string, Suburb>
     */
    private function suburbs(): array
    {
        $rows = [
            ['Seaview', '4561', -26.6500, 153.1000],
            ['Northbank', '4560', -26.6800, 153.0500],
            ['Hillcrest', '4562', -26.6200, 153.0300],
            ['Parkside', '4563', -26.6000, 153.0600],
            ['Bayview', '4564', -26.5800, 153.0900],
        ];

        $suburbs = [];
        foreach ($rows as $i => [$name, $postcode, $lat, $lng]) {
            $suburbs[$name] = Suburb::query()->updateOrCreate(
                ['name' => $name, 'postcode' => $postcode, 'state' => 'QLD'],
                ['latitude' => (string) $lat, 'longitude' => (string) $lng],
            );

            // Demo suburb medians so the free estimate has something to show. Labelled as demo
            // data on every estimate; real medians come from `soldly:medians:import`.
            foreach (['house' => 1_050_000, 'unit' => 640_000] as $type => $price) {
                SuburbMedian::query()->firstOrCreate(
                    ['suburb_id' => $suburbs[$name]->id, 'property_type' => $type],
                    ['median_price' => $price + $i * 35_000, 'sales_count' => 30 + $i, 'period_end' => now()->subMonth()->endOfMonth()->toDateString(), 'source' => 'Demo data, not real prices'],
                );
            }
        }

        return $suburbs;
    }

    private function user(string $name, string $email): User
    {
        $user = User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => Hash::make('password')]);

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(string $uniqueId, array $attributes, ListingStatus $status): Listing
    {
        /** @var Suburb $suburb */
        $suburb = $attributes['suburb'];
        unset($attributes['suburb']);

        $listing = Listing::acrossAgencies()->firstOrNew(['agency_id' => $attributes['agency_id'], 'reaxml_unique_id' => $uniqueId]);
        $listing->fill([
            'listing_type' => ListingType::Sale,
            'category' => PropertyCategory::Residential,
            'property_type' => 'house',
            'sale_method' => SaleMethod::PrivateTreaty,
            'suburb_id' => $suburb->id,
            'suburb_name' => $suburb->name,
            'state' => $suburb->state,
            'postcode' => $suburb->postcode,
            'latitude' => $suburb->latitude,
            'longitude' => $suburb->longitude,
            'description' => 'Sample listing for the SoldSolo demo.',
            ...$attributes,
        ]);
        $listing->status = $status;
        $listing->listed_at ??= $status === ListingStatus::Draft ? null : now()->subDays(18);
        $listing->save();

        return $listing;
    }

    /**
     * @param  array<string, PortalListingStatus>  $statuses
     */
    private function portalStatuses(Listing $listing, array $statuses): void
    {
        foreach ($statuses as $key => $status) {
            $portal = Portal::query()->where('key', $key)->first();

            if ($portal === null) {
                continue;
            }

            ListingPortalState::query()->updateOrCreate(
                ['listing_id' => $listing->id, 'portal_id' => $portal->id],
                ['status' => $status, 'last_sent_at' => now()->subMinutes(14), 'last_live_at' => $status === PortalListingStatus::Live ? now()->subMinutes(2) : null],
            );
        }
    }

    private function enquiry(Listing $listing, string $name, string $email, EnquirySource $source, string $message, ?int $buyerId, ?int $assignedTo): void
    {
        Enquiry::acrossAgencies()->firstOrCreate(
            ['listing_id' => $listing->id, 'email' => $email],
            [
                'agency_id' => $listing->agency_id,
                'buyer_id' => $buyerId,
                'assigned_to' => $assignedTo,
                'source' => $source,
                'status' => EnquiryStatus::New,
                'name' => $name,
                'message' => $message,
                'received_at' => now()->subMinutes(40),
            ],
        );
    }
}
