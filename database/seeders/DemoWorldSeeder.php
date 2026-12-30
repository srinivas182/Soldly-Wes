<?php

namespace Database\Seeders;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Models\Office;
use App\Domain\Agent\Models\CommissionSplit;
use App\Domain\Agent\Tasks;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Payments;
use App\Domain\Buyer\Models\SavedHome;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Copilot\Models\CopilotRequest;
use App\Domain\Crm\CrmSync;
use App\Domain\Crm\Models\CrmConflict;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Crm\Models\CrmLink;
use App\Domain\Demo\DemoFloorPlan;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\Inspections;
use App\Domain\Leads\BuyerScores;
use App\Domain\Leads\Models\Appraisal;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Listing\Coach\PriceSpeedCoach;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Media\MediaLibrary;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Offer\OfferRoom;
use App\Domain\Offer\Offers;
use App\Domain\Sale\Sales;
use App\Domain\Seller\Checkout\SellerCheckout;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\Models\StorefrontPaymentAccount;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * The full demo world for the prospect test site (Sprint 14.6), on top of DemoSeeder: listings at
 * every stage with photos, buyers, inspections with feedback, competing offers, sales in
 * progress, a seller pipeline, tasks, inbox conversations, a sandbox CRM and copilot history.
 * Dates are set relative to today, so "My day" is always full. Run after DemoSeeder; it expects
 * a fresh database (the nightly reset starts from one).
 */
class DemoWorldSeeder extends Seeder
{
    /** Freely licensed photos (Unsplash licence). If they can't be downloaded, drawn placeholders are used. */
    private const PHOTOS = [
        'exterior' => ['photo-1568605114967-8130f3a36994', 'photo-1570129477492-45c003edd2be', 'photo-1564013799919-ab600027ffc6', 'photo-1600596542815-ffad4c1539a9', 'photo-1600585154340-be6161a56a0c', 'photo-1512917774080-9991f1c4c750', 'photo-1580587771525-78b9dba3b914', 'photo-1613490493576-7fde63acd811'],
        'living' => ['photo-1600210492486-724fe5c67fb0', 'photo-1502672260266-1c1ef2d93688', 'photo-1522708323590-d24dbb6b0267', 'photo-1600607687939-ce8a6c25118c'],
        'kitchen' => ['photo-1556909114-f6e7ad7d3136', 'photo-1484154218962-a197022b5858', 'photo-1600566753190-17f0baa2a6c3'],
        'bedroom' => ['photo-1505693416388-ac5ce068fe85', 'photo-1540518614846-7eded433c457'],
        'bathroom' => ['photo-1552321554-5fefe8c9ef14', 'photo-1584622650111-993a426fbf0a'],
    ];

    private Agency $agency;

    private Office $office;

    /** @var array<string, User> */
    private array $people = [];

    /** @var array<string, Suburb> */
    private array $suburbs = [];

    /** @var array<string, string|null> */
    private array $downloaded = [];

    /** @var array<string, Contact> */
    private array $buyers = [];

    public function run(): void
    {
        $this->agency = Agency::query()->where('slug', 'northbank-property')->firstOrFail();
        $this->office = Office::query()->where('agency_id', $this->agency->id)->firstOrFail();
        foreach (['jess', 'sam', 'aisha', 'tom'] as $key) {
            $this->people[$key] = User::query()->where('email', "{$key}@northbank.soldly.test")->firstOrFail();
        }
        foreach (['kate@seller', 'raj@seller', 'grace@seller', 'mia@buyer'] as $email) {
            $this->people[Str::before($email, '@')] = User::query()->where('email', "{$email}.soldly.test")->firstOrFail();
        }
        $this->people['ben'] = $this->user('Ben Carter', 'ben@northbank.soldly.test');
        $this->agency->memberships()->updateOrCreate(['user_id' => $this->people['ben']->id], ['role' => AgencyRole::Agent, 'status' => MembershipStatus::Active, 'joined_at' => now()->subMonths(8)]);
        AgentProfile::query()->updateOrCreate(['agency_id' => $this->agency->id, 'user_id' => $this->people['ben']->id],
            ['office_id' => $this->office->id, 'slug' => 'ben-carter', 'title' => 'Sales agent', 'licence_state' => 'QLD']);
        $this->suburbs = self::demoSuburbs();

        $this->subscription();
        $listings = $this->listings() + $this->privateHomes(); // Sprint 70.8: more private sellers for Homes for sale
        $this->step('setup', fn () => $this->setup($listings));
        $this->step('photos', fn () => $this->photosFor($listings));
        $this->step('inspections', fn () => $this->inspections($listings));
        $this->step('conversations', fn () => $this->conversations($listings));
        $this->step('offers', fn () => $this->offers($listings));
        $this->step('pipeline', fn () => $this->pipeline());
        $this->step('tasks', fn () => $this->tasks($listings));
        $this->step('earnings', fn () => $this->earnings());
        $this->step('crm', fn () => $this->crm());
        $this->step('copilot', fn () => $this->copilot());
        $this->step('buyer', fn () => $this->buyer($listings));
        $this->step('tidy', fn () => $this->tidy($listings));
        $this->step('marketing', fn () => $this->marketingConsent()); // Sprint 25.1: so demo campaigns reach someone
        $this->step('receipts', fn () => $this->sellerReceipt()); // Sprint 26.4: Kate's paid package, so Receipts has something
        $this->step('portals', fn () => $this->portals($listings)); // last: earlier steps re-queue portal sends
        $this->step('coach', function () use ($listings): void { // this week's price and speed coach checks (Sprint 16.1)
            foreach ($listings as $listing) {
                $listing->refresh();
                if (in_array($listing->status->value, PriceSpeedCoach::LIVE, true)) {
                    app(PriceSpeedCoach::class)->check($listing);
                }
            }
        });
    }

    /** @param  array<string, Listing>  $l */
    private function portals(array $l): void
    {
        foreach (Portal::query()->whereIn('key', ['rea', 'domain', 'homely'])->get() as $portal) {
            foreach ($l as $key => $listing) {
                if ($key === 'wattle' || $listing->seller_id !== null) {
                    continue;
                }
                ListingPortalState::query()->updateOrCreate(['listing_id' => $listing->id, 'portal_id' => $portal->id], [
                    'status' => PortalListingStatus::Live,
                    'last_sent_at' => now()->subHours(3), 'last_live_at' => now()->subHours(3),
                ]);
            }
        }
    }

    /**
     * A working agency answers its buyers: conversations about sold homes, and anything older than
     * three days, are marked done so the inbox shows a realistic handful waiting.
     *
     * @param  array<string, Listing>  $l
     */
    private function tidy(array $l): void
    {
        Conversation::query()->where('agency_id', $this->agency->id)
            ->where(fn ($q) => $q->whereIn('listing_id', [$l['coral']->id, $l['kingfisher']->id, $l['banksia']->id])->orWhere('last_message_at', '<', now()->subDays(3))->orWhere('waiting_since', '<', now()->subDays(3)))
            ->update(['status' => 'done', 'waiting_since' => null]);
    }

    /** Each part is independent: one failing doesn't stop the rest of the demo being built. */
    /** Kate paid for the Plus package on Northbank's storefront five weeks ago, with its tax invoice. */
    private function sellerReceipt(): void
    {
        $listing = Listing::acrossAgencies()->where('reaxml_unique_id', 'demo-elm-court')->first();
        if ($listing === null || Order::query()->where('listing_id', $listing->id)->exists()) {
            return;
        }
        Carbon::setTestNow(now()->subWeeks(5));
        $order = app(SellerCheckout::class)->createOrder($listing, $this->people['kate'], 'plus', [], null);
        app(Payments::class)->markPaid($order, 'pi_demo_elm_court', 'card');
        Carbon::setTestNow();
    }

    private function step(string $name, callable $fn): void
    {
        try {
            DB::transaction(fn () => $fn()); // a savepoint, so a failed step leaves nothing half-done
        } catch (Throwable $e) {
            Carbon::setTestNow();
            $this->command->warn("Demo world: {$name} skipped: ".$e->getMessage());
            report($e);
        } finally {
            Carbon::setTestNow();
        }
    }

    /** Runs a step as if it happened at another time, so dates and history look real. */
    private function at(Carbon $when, callable $fn): mixed
    {
        Carbon::setTestNow($when);
        try {
            return $fn();
        } finally {
            Carbon::setTestNow();
        }
    }

    private function user(string $name, string $email): User
    {
        $user = User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => Hash::make((string) config('soldly.demo.password', 'password'))]);
        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();

        return $user;
    }

    private function subscription(): void
    {
        $plan = AgencyPlan::query()->where('slug', 'pro')->first();
        if ($plan === null) {
            return;
        }
        AgencySubscription::query()->updateOrCreate(['agency_id' => $this->agency->id], [
            'agency_plan_id' => $plan->id, 'interval' => 'month', 'status' => SubscriptionStatus::Active,
            'current_period_ends_at' => now()->addDays(19),
        ]);
    }

    /**
     * A fully set-up agency: brand logo, payments, portals connected, card on file, and listings
     * live on the portals with a few weeks of views.
     *
     * @param  array<string, Listing>  $l
     */
    private function setup(array $l): void
    {
        $storefront = Storefront::query()->where('agency_id', $this->agency->id)->first();
        if ($storefront !== null) {
            $path = "storefronts/{$storefront->id}/northbank-logo.png";
            Storage::disk('public')->put($path, $this->logo());
            $storefront->forceFill(['logo_path' => $path])->save();
            if (! SellerPackage::query()->where('storefront_id', $storefront->id)->exists()) {
                foreach (SellerPackage::query()->where('storefront_id', '!=', $storefront->id)->orWhereNull('storefront_id')->orderBy('sort_order')->get()->unique('slug') as $package) {
                    $copy = $package->replicate();
                    $copy->storefront_id = $storefront->id;
                    $copy->save(); // the agency sells the same packages as SoldSolo in the demo
                }
            }
            StorefrontPaymentAccount::query()->updateOrCreate(['storefront_id' => $storefront->id], [
                'stripe_account_id' => 'acct_demo_northbank', 'status' => 'active', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true, 'connected_at' => now()->subMonths(6),
            ]);
        }
        AgencySubscription::query()->where('agency_id', $this->agency->id)->update(['stripe_subscription_id' => 'sub_demo_northbank']);
        $this->agency->forceFill(['stripe_customer_id' => 'cus_demo_northbank'])->save();
        foreach (Portal::query()->whereIn('key', ['rea', 'domain', 'homely'])->get() as $portal) {
            AgencyPortalAccount::acrossAgencies()->updateOrCreate(['agency_id' => $this->agency->id, 'portal_id' => $portal->id], [
                'portal_agency_id' => 'NBK'.$portal->id, 'status' => 'connected', 'connected_at' => now()->subMonths(6), 'last_synced_at' => now()->subMinutes(12),
            ]);
        }
        foreach ($l as $key => $listing) {
            if ($listing->listed_at === null) {
                continue;
            }
            $days = min(28, (int) $listing->listed_at->diffInDays(now()));
            for ($d = 0; $d <= $days; $d++) {
                DB::table('listing_views')->updateOrInsert(['listing_id' => $listing->id, 'date' => now('Australia/Sydney')->subDays($d)->toDateString()],
                    ['views' => max(3, (int) (60 / ($d + 2)) + random_int(2, 14))]);
            }
        }
    }

    private function logo(): string
    {
        $img = imagecreatetruecolor(400, 400);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 30, 58, 95));
        $white = (int) imagecolorallocate($img, 255, 255, 255);
        imagefilledpolygon($img, [80, 210, 200, 100, 320, 210], $white);
        imagefilledrectangle($img, 115, 205, 285, 310, $white);
        imagefilledrectangle($img, 180, 240, 220, 310, (int) imagecolorallocate($img, 30, 58, 95));
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    // ---- Listings ---------------------------------------------------------------------------------

    /** @return array<string, Listing> */
    private function listings(): array
    {
        $l = [];
        $find = fn (string $id) => Listing::acrossAgencies()->where('agency_id', $this->agency->id)->where('reaxml_unique_id', $id)->firstOrFail();
        $l['elm'] = $find('demo-elm-court');
        $l['ridge'] = Listing::acrossAgencies()->whereNull('agency_id')->where('reaxml_unique_id', 'demo-ridge-street')->firstOrFail(); // HQ private sale (Sprint 69.4)
        $l['bay'] = $find('demo-bay-road');
        $l['harbour'] = $find('demo-harbour-road');
        $l['wattle'] = $find('demo-wattle-avenue');
        $descriptions = [
            'elm' => "A north-facing family home on a quiet court, a short walk to Seaview beach.\n\nThe open-plan kitchen, living and dining area flows out to a covered deck and a solar-heated pool. Four bedrooms, the main with an ensuite and walk-in robe, and a separate study nook.\n\nSolar panels, ducted air conditioning and a double garage with internal access.",
            'ridge' => "Renovated from top to bottom, this Hillcrest home is an easy walk to the primary school, cafes and shops.\n\nNew kitchen with stone benchtops, polished timber floors, three good-sized bedrooms and two bathrooms. The level backyard has room for kids and pets.",
            'bay' => "A two-bedroom apartment on the river, in the middle of everything Northbank offers.\n\nFloor-to-ceiling glass, a balcony with river views, two bathrooms and a secure car space. Walk to the ferry, restaurants and the city.",
            'harbour' => "An elevated four-bedroom home with water glimpses from the living areas and main bedroom.\n\nGenerous family layout across two levels, a sunny deck, and a double garage. Close to Bayview village and the harbour foreshore.",
        ];
        foreach ($descriptions as $key => $text) {
            $l[$key]->forceFill(['description' => $text])->save();
        }
        $l['bay']->forceFill(['lead_agent_id' => $this->people['sam']->id])->save();

        $new = [
            'fig' => ['demo-fig-tree-lane', 'sam', 'Seaview', ['street_number' => '9', 'street_name' => 'Fig Tree Lane', 'price_display' => '$1.2m - $1.3m', 'price_min' => 1200000, 'price_max' => 1300000, 'bedrooms' => 4, 'bathrooms' => 3, 'car_spaces' => 2, 'land_area' => '720', 'features' => ['pool', 'air_conditioning', 'outdoor_entertaining'], 'headline' => 'Family home with pool and room for everyone',
                'description' => "Set on a 720 square metre block in Seaview's favourite street, this four-bedroom home has space inside and out.\n\nTwo living areas, a kitchen with butler's pantry, three bathrooms and a covered alfresco area beside the pool."], ListingStatus::Active, 9],
            'ocean' => ['demo-ocean-parade', 'aisha', 'Bayview', ['street_number' => '31', 'street_name' => 'Ocean Parade', 'sale_method' => SaleMethod::Auction, 'auction_at' => now('Australia/Brisbane')->addDays(20)->setTime(11, 0), 'price_display' => 'Auction', 'price_min' => 1650000, 'price_max' => 1800000, 'bedrooms' => 5, 'bathrooms' => 3, 'car_spaces' => 2, 'features' => ['air_conditioning', 'solar_panels'], 'headline' => 'Beachfront living on Ocean Parade',
                'description' => "Wake up to ocean views from this five-bedroom home directly across from the beach.\n\nLight-filled living, a chef's kitchen, and decks on both levels made for summer."], ListingStatus::Active, 14],
            'station' => ['demo-station-street', 'aisha', 'Northbank', ['unit_number' => '4', 'street_number' => '18', 'street_name' => 'Station Street', 'property_type' => 'unit', 'price_display' => '$620,000', 'price_min' => 620000, 'price_max' => 620000, 'bedrooms' => 2, 'bathrooms' => 1, 'car_spaces' => 1, 'headline' => 'First home or investment, walk to the station',
                'description' => "A tidy two-bedroom unit in a small, well-kept block, a two-minute walk to Northbank station.\n\nRenovated bathroom, open living with a balcony, and a lock-up garage."], ListingStatus::Active, 31],
            'banksia' => ['demo-banksia-crescent', 'sam', 'Parkside', ['street_number' => '15', 'street_name' => 'Banksia Crescent', 'price_display' => 'Offers over $890,000', 'sale_method' => SaleMethod::OffersOver, 'price_min' => 890000, 'price_max' => 950000, 'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 2, 'features' => ['air_conditioning'], 'headline' => 'Low-maintenance living opposite the park',
                'description' => "Opposite Parkside's main reserve, this three-bedroom home is ready to move into.\n\nOpen living, a modern kitchen, two bathrooms and a low-care courtyard garden."], ListingStatus::Active, 26],
            'coral' => ['demo-coral-street', 'ben', 'Seaview', ['street_number' => '2', 'street_name' => 'Coral Street', 'price_display' => '$1,050,000', 'price_min' => 1050000, 'price_max' => 1050000, 'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1, 'headline' => 'Beach cottage two streets from the sand',
                'description' => 'A charming three-bedroom cottage two streets from Seaview beach, with a sunny deck and a big backyard.'], ListingStatus::Active, 38],
            'kingfisher' => ['demo-kingfisher-drive', 'aisha', 'Hillcrest', ['street_number' => '47', 'street_name' => 'Kingfisher Drive', 'price_display' => '$975,000', 'price_min' => 975000, 'price_max' => 975000, 'bedrooms' => 4, 'bathrooms' => 2, 'car_spaces' => 2, 'headline' => 'Family home in a quiet Hillcrest street',
                'description' => 'Four bedrooms, two living areas and a big backyard in one of Hillcrest’s quietest streets.'], ListingStatus::Active, 64],
        ];
        foreach ($new as $key => [$id, $agent, $suburb, $attributes, $status, $days]) {
            $s = $this->suburbs[$suburb];
            $listing = Listing::acrossAgencies()->firstOrNew(['agency_id' => $this->agency->id, 'reaxml_unique_id' => $id]);
            $listing->fill([
                'listing_type' => ListingType::Sale, 'category' => PropertyCategory::Residential, 'property_type' => 'house', 'sale_method' => SaleMethod::PrivateTreaty,
                'suburb_id' => $s->id, 'suburb_name' => $s->name, 'state' => $s->state, 'postcode' => $s->postcode, 'latitude' => $s->latitude, 'longitude' => $s->longitude,
                'lead_agent_id' => $this->people[$agent]->id, 'office_id' => $this->office->id, 'display_street_address' => true, ...$attributes,
            ]);
            $listing->status = $status;
            $listing->listed_at = now()->subDays($days);
            $listing->save();
            $l[$key] = $listing;
        }

        return $l;
    }

    /**
     * The five demo suburbs (Sprint 70.11). By name, postcode and state, not name alone: on a site with the full
     * Australian suburb list, "Seaview" alone found Seaview VIC and "Parkside" found Parkside SA (retest set 3).
     *
     * @return array<string, Suburb>
     */
    public static function demoSuburbs(): array
    {
        $out = [];
        foreach (DemoSeeder::SUBURBS as $name => $postcode) {
            $suburb = Suburb::query()->where('name', $name)->where('postcode', $postcode)->where('state', 'QLD')->first();
            if ($suburb !== null) {
                $out[$name] = $suburb;
            }
        }

        return $out;
    }

    /**
     * Puts demo homes that were seeded into a same-named suburb elsewhere back into the demo suburb (Sprint 70.11).
     * Only listings the demo made (their id starts "demo-"); real listings are never touched.
     *
     * @param  array<string, Suburb>  $suburbs
     */
    public static function moveDemoHomesToDemoSuburbs(array $suburbs): int
    {
        $moved = 0;
        foreach ($suburbs as $name => $s) {
            $moved += Listing::acrossAgencies()->where('reaxml_unique_id', 'like', 'demo-%')->where('suburb_name', $name)
                ->where(fn ($q) => $q->where('suburb_id', '!=', $s->id)->orWhereNull('suburb_id'))
                ->update(['suburb_id' => $s->id, 'state' => $s->state, 'postcode' => $s->postcode, 'latitude' => $s->latitude, 'longitude' => $s->longitude]);
        }

        return $moved;
    }

    /**
     * Only the six private sellers' homes, with their photos (Sprint 70.9), for a demo site built before 70.8. Safe to
     * run on a site with real accounts: it only adds the demo homes, and running it again changes nothing.
     */
    public function addPrivateHomes(): void
    {
        $this->suburbs = self::demoSuburbs();
        if (count($this->suburbs) < 5) {
            $this->command->warn('The demo suburbs are not there yet: run the demo seeder first.');

            return;
        }
        $moved = self::moveDemoHomesToDemoSuburbs($this->suburbs);
        if ($moved > 0) {
            $this->command->info("Moved {$moved} demo homes back to the demo suburbs in Queensland.");
        }
        $homes = $this->privateHomes();
        $this->photosFor($homes);
        $this->command->info('Six demo private homes are on Homes for sale.');
    }

    /**
     * Six more homes private sellers are selling on Soldly Homes (Sprint 70.8), so "Homes for sale" on the main site and
     * HQ's Live listings have real stock to show: real photos, open homes and buyer leads.
     *
     * @return array<string, Listing>
     */
    private function privateHomes(): array
    {
        $homes = [
            'jacaranda' => ['Lucy Tran', 'lucy@seller.soldly.test', 'Bayview', ['street_number' => '21', 'street_name' => 'Jacaranda Avenue', 'sale_method' => SaleMethod::OffersOver, 'price_display' => 'Offers over $1,280,000', 'price_min' => 1280000, 'price_max' => 1350000, 'bedrooms' => 4, 'bathrooms' => 2, 'car_spaces' => 2, 'land_area' => '690', 'features' => ['air_conditioning', 'outdoor_entertaining', 'solar_panels'],
                'headline' => 'Light-filled family home under the jacarandas', 'description' => "A four-bedroom home on a 690 square metre block in one of Bayview's leafiest streets.\n\nOpen-plan living opens to a covered deck and a flat lawn. Ducted air conditioning, solar panels and a double garage."], ListingStatus::Active, 3, 'plus'],
            'esplanade' => ['Peter Walsh', 'peter@seller.soldly.test', 'Seaview', ['unit_number' => '5', 'street_number' => '12', 'street_name' => 'The Esplanade', 'property_type' => 'apartment', 'price_display' => '$785,000', 'price_min' => 785000, 'price_max' => 785000, 'bedrooms' => 2, 'bathrooms' => 2, 'car_spaces' => 1, 'features' => ['air_conditioning', 'balcony'],
                'headline' => 'Beachfront apartment with ocean views', 'description' => "Watch the sun rise over the ocean from this two-bedroom apartment across the road from Seaview beach.\n\nBoth bedrooms have their own bathroom, and the balcony runs the width of the living area. Secure parking and a lift."], ListingStatus::Active, 6, 'essentials'],
            'lillypilly' => ['Anika Shah', 'anika@seller.soldly.test', 'Parkside', ['street_number' => '33', 'street_name' => 'Lilly Pilly Court', 'price_display' => '$865,000', 'price_min' => 865000, 'price_max' => 865000, 'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 2, 'land_area' => '560', 'features' => ['air_conditioning'],
                'headline' => 'Quiet court, easy living, walk to the park', 'description' => "A neat three-bedroom home at the end of a quiet court, two minutes' walk from Parkside's reserve.\n\nRenovated kitchen, two bathrooms and a low-care garden with room for a vegie patch."], ListingStatus::Active, 11, 'essentials'],
            'tallowwood' => ['Marco Rossi', 'marco@seller.soldly.test', 'Northbank', ['street_number' => '9', 'street_name' => 'Tallowwood Close', 'property_type' => 'townhouse', 'price_display' => '$735,000', 'price_min' => 735000, 'price_max' => 735000, 'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1, 'features' => ['air_conditioning'],
                'headline' => 'Modern townhouse close to the river and station', 'description' => "A three-bedroom townhouse in a small complex of eight, a short walk to the river path and Northbank station.\n\nOpen living downstairs with a private courtyard, three bedrooms upstairs and a lock-up garage."], ListingStatus::Active, 2, 'plus'],
            'grevillea' => ['Helen Ng', 'helen@seller.soldly.test', 'Parkside', ['street_number' => '48', 'street_name' => 'Grevillea Road', 'price_display' => '$1.35m - $1.45m', 'price_min' => 1350000, 'price_max' => 1450000, 'bedrooms' => 5, 'bathrooms' => 3, 'car_spaces' => 2, 'land_area' => '820', 'features' => ['pool', 'air_conditioning', 'outdoor_entertaining'],
                'headline' => 'Five bedrooms, a pool and room for everyone', 'description' => "Space for the whole family on an 820 square metre block: five bedrooms, three bathrooms and two living areas.\n\nThe kitchen looks over the pool and the outdoor kitchen. A rare find this close to Parkside's schools."], ListingStatus::Active, 15, 'plus'],
            'paperbark' => ['Sean Doyle', 'sean@seller.soldly.test', 'Seaview', ['street_number' => '17', 'street_name' => 'Paperbark Street', 'sale_method' => SaleMethod::OffersOver, 'price_display' => 'Offers over $920,000', 'price_min' => 920000, 'price_max' => 980000, 'bedrooms' => 3, 'bathrooms' => 1, 'car_spaces' => 1, 'land_area' => '505',
                'headline' => 'Classic beach cottage, three streets from the sand', 'description' => "A charming three-bedroom cottage with polished floors, high ceilings and a sunny back deck.\n\nThree streets from the beach and an easy walk to Seaview's cafes."], ListingStatus::UnderOffer, 24, 'essentials'],
        ];
        $out = [];
        foreach ($homes as $key => [$name, $email, $suburb, $attributes, $status, $days, $package]) {
            $s = $this->suburbs[$suburb];
            $seller = $this->user($name, $email);
            // The same password as every other demo sign-in, as the test guides say (retest, 30 Dec 2026).
            $seller->forceFill(['signed_up_as' => 'seller', 'email_verified_at' => now()->subDays($days + 2), 'password' => Hash::make('password')])->save();
            $listing = Listing::acrossAgencies()->firstOrNew(['agency_id' => null, 'reaxml_unique_id' => "demo-private-{$key}"]);
            $listing->fill([
                'listing_type' => ListingType::Sale, 'category' => PropertyCategory::Residential, 'property_type' => 'house', 'sale_method' => SaleMethod::PrivateTreaty,
                'suburb_id' => $s->id, 'suburb_name' => $s->name, 'state' => $s->state, 'postcode' => $s->postcode, 'latitude' => $s->latitude, 'longitude' => $s->longitude,
                'seller_id' => $seller->id, 'display_street_address' => true, 'seller_manages_inspections' => true,
                'seller_package_id' => SellerPackage::query()->whereNull('storefront_id')->where('slug', $package)->value('id'),
                'package_paid_at' => now()->subDays($days + 1), ...$attributes,
            ]);
            $listing->status = $status;
            $listing->listed_at = now()->subDays($days);
            if ($status === ListingStatus::UnderOffer) {
                $listing->under_offer_at = now()->subDays(2);
            }
            $listing->save();
            $out[$key] = $listing;
        }

        // Open homes this week, and buyer leads (as HQ sees them on Live listings).
        $tz = 'Australia/Brisbane';
        $saturday = now($tz)->next('Saturday');
        foreach (['jacaranda' => [9, 0], 'lillypilly' => [10, 30], 'grevillea' => [12, 0], 'tallowwood' => [11, 15]] as $key => [$h, $m]) {
            $start = $saturday->copy()->setTime($h, $m)->utc();
            if (! isset($out[$key])) {
                continue;
            }
            $out[$key]->inspections()->firstOrCreate(['starts_at' => $start], ['type' => InspectionType::OpenHome, 'ends_at' => $start->copy()->addMinutes(30), 'added_by_seller' => true]);
        }
        $leads = [
            'jacaranda' => [['Chloe Martin', 'Is the deck covered all the way? We would love to see it Saturday.'], ['Arjun Patel', 'Has the roof been checked recently?'], ['Sophie Walker', 'Is the price negotiable for a quick settlement?'], ['Jack Nguyen', 'Can I book a private time on Sunday?']],
            'esplanade' => [['Ella Thompson', 'What are the body corporate fees?'], ['Noah Brown', 'Is the car space on title?']],
            'lillypilly' => [['Grace Lee', 'How old is the kitchen renovation?'], ['Liam Wilson', 'Any flooding in the area?'], ['Zoe Clarke', 'We are pre-approved. Can we come Saturday?']],
            'tallowwood' => [['Ava Robinson', 'Are pets allowed in the complex?']],
            'grevillea' => [['Oliver King', 'Is the pool heated?'], ['Mia Scott', 'Which school catchment is it in?'], ['Ethan Hall', 'Can we see the building report?'], ['Isla Young', 'Would the owners consider $1.3m?'], ['Lucas Green', 'Is the outdoor kitchen included?']],
            'paperbark' => [['Ruby Adams', 'Is it still available?'], ['Henry Baker', 'Did the owners accept an offer?']],
        ];
        $sources = [EnquirySource::Storefront, EnquirySource::RealEstateComAu, EnquirySource::Domain, EnquirySource::Storefront];
        Enquiry::withoutEvents(function () use ($leads, $out, $sources): void {
            foreach ($leads as $key => $rows) {
                if (! isset($out[$key])) {
                    continue;
                }
                foreach ($rows as $n => [$name, $message]) {
                    $replied = $n < count($rows) - 1; // the newest one is still waiting for the seller
                    Enquiry::query()->firstOrCreate(['listing_id' => $out[$key]->id, 'email' => Str::slug($name, '.').'@example.com'], [
                        'agency_id' => null, 'source' => $sources[$n % 4], 'status' => $replied ? EnquiryStatus::Replied : EnquiryStatus::New,
                        'name' => $name, 'phone' => '04'.str_pad((string) (12345678 + $n * 1111), 8, '0', STR_PAD_LEFT), 'message' => $message,
                        'received_at' => now()->subDays(count($rows) - $n)->subHours(3), 'first_replied_at' => $replied ? now()->subDays(count($rows) - $n)->subHour() : null,
                    ]);
                }
            }
        });
        foreach ($out as $listing) {
            foreach (Enquiry::query()->where('listing_id', $listing->id)->get() as $enquiry) {
                app(BuyerScores::class)->rescore($enquiry);
            }
        }
        foreach (Portal::query()->whereIn('key', ['rea', 'domain'])->get() as $portal) {
            foreach ($out as $listing) {
                ListingPortalState::query()->updateOrCreate(['listing_id' => $listing->id, 'portal_id' => $portal->id], [
                    'status' => PortalListingStatus::Live, 'last_sent_at' => now()->subHours(5), 'last_live_at' => now()->subHours(5),
                ]);
            }
        }

        return $out;
    }

    /** @param  array<string, Listing>  $listings */
    private function photosFor(array $listings): void
    {
        $library = app(MediaLibrary::class);
        $i = 0;
        foreach ($listings as $key => $listing) {
            if ($key === 'wattle' || $listing->media()->where('type', MediaType::Photo->value)->exists()) {
                continue;
            }
            $set = [
                ['exterior', self::PHOTOS['exterior'][$i % 8]],
                ['living', self::PHOTOS['living'][$i % 4]],
                ['kitchen', self::PHOTOS['kitchen'][$i % 3]],
                ['bedroom', self::PHOTOS['bedroom'][$i % 2]],
                ['bathroom', self::PHOTOS['bathroom'][$i % 2]],
            ];
            $by = User::query()->find($listing->lead_agent_id ?? $listing->seller_id) ?? $this->people['jess'];
            foreach ($set as [$room, $photo]) {
                $bytes = $this->photo($photo, $room, $listing->displayAddress());
                $media = $library->addBytes($listing, $bytes, "{$room}.jpg", MediaType::Photo, $by, mime: 'image/jpeg', extension: 'jpg');
                $media->forceFill(['room' => $room])->save();
            }
            $i++;
        }
        $this->floorPlansFor($listings);
    }

    /**
     * A floor plan for every demo home (Sprint 51.4): homes for sale need one before they go for approval.
     *
     * @param  array<string, Listing>  $listings
     */
    private function floorPlansFor(array $listings): void
    {
        $library = app(MediaLibrary::class);
        foreach ($listings as $key => $listing) {
            if ($key === 'wattle' || $listing->media()->where('type', MediaType::FloorPlan->value)->exists()) {
                continue;
            }
            $by = User::query()->find($listing->lead_agent_id ?? $listing->seller_id) ?? $this->people['jess'];
            $plan = DemoFloorPlan::draw(max(1, (int) $listing->bedrooms), max(1, (int) $listing->bathrooms), (int) $listing->car_spaces > 0);
            $library->addBytes($listing, $plan, 'floor-plan.png', MediaType::FloorPlan, $by, mime: 'image/png', extension: 'png');
        }
    }

    private function photo(string $id, string $room, string $address): string
    {
        if (! array_key_exists($id, $this->downloaded)) {
            $this->downloaded[$id] = null;
            try {
                $response = Http::timeout(20)->get("https://images.unsplash.com/{$id}", ['w' => 1600, 'q' => 80, 'fm' => 'jpg', 'fit' => 'crop']);
                $body = $response->body();
                if ($response->successful() && strlen($body) > 20000 && str_starts_with($body, "\xFF\xD8")) {
                    $this->downloaded[$id] = $body;
                }
            } catch (Throwable) {
                // drawn placeholder below
            }
        }

        return $this->downloaded[$id] ?? $this->bundled($room, $id) ?? $this->drawn($room, $address);
    }

    /** Real photos kept with the app (free-to-use Pexels photos, as in the website templates), when the download fails (Sprint 51.4). */
    private const BUNDLED = [
        'exterior' => ['house-dusk-blue', 'house-white-modern', 'house-garden', 'house-contemporary', 'house-timber-modern', 'house-white-gable', 'house-single-storey', 'house-bungalow', 'house-cottage', 'house-lawn-wide'],
        'living' => ['living-bright', 'living-curved', 'living-loft'],
        'kitchen' => ['kitchen-island', 'kitchen-open', 'kitchen-white', 'kitchen-pendants', 'kitchen-brick'],
        'bedroom' => ['bedroom-soft', 'bedroom-twin', 'bedroom-hotel'],
        'bathroom' => ['bathroom'],
    ];

    private function bundled(string $room, string $id): ?string
    {
        $names = self::BUNDLED[$room] ?? self::BUNDLED['exterior'];
        $file = public_path('images/site-templates/library/'.$names[abs(crc32($id)) % count($names)].'.jpg');
        $bytes = is_file($file) ? file_get_contents($file) : false;

        return is_string($bytes) && $bytes !== '' ? $bytes : null;
    }

    /** A clean drawn picture used when the photos can't be downloaded. */
    private function drawn(string $room, string $address): string
    {
        $w = 1200;
        $h = 800;
        $img = imagecreatetruecolor($w, $h);
        $palette = ['exterior' => [[147, 197, 253], [21, 94, 117]], 'living' => [[254, 243, 199], [180, 83, 9]], 'kitchen' => [[236, 252, 203], [63, 98, 18]], 'bedroom' => [[237, 233, 254], [91, 33, 182]], 'bathroom' => [[207, 250, 254], [14, 116, 144]]];
        [$top, $accent] = $palette[$room] ?? $palette['exterior'];
        for ($y = 0; $y < $h; $y++) {
            $t = $y / $h;
            $c = imagecolorallocate($img, (int) ($top[0] * (1 - $t * 0.35)), (int) ($top[1] * (1 - $t * 0.35)), (int) ($top[2] * (1 - $t * 0.35)));
            imageline($img, 0, $y, $w, $y, (int) $c);
        }
        $a = (int) imagecolorallocate($img, $accent[0], $accent[1], $accent[2]);
        $white = (int) imagecolorallocate($img, 255, 255, 255);
        imagefilledrectangle($img, 375, 390, 825, 675, $a);
        imagefilledpolygon($img, [338, 405, 600, 195, 863, 405], $a);
        imagefilledrectangle($img, 555, 525, 645, 675, $white);
        imagefilledrectangle($img, 420, 450, 510, 525, $white);
        imagefilledrectangle($img, 690, 450, 780, 525, $white);
        imagestring($img, 5, 40, $h - 60, 'Demo photo: '.ucfirst($room).', '.$address, $white);
        ob_start();
        imagejpeg($img, null, 85);

        return (string) ob_get_clean();
    }

    // ---- Buyers, inspections and the inbox ----------------------------------------------------------

    /** @return array<string, Contact> */
    private function buyers(): array
    {
        if ($this->buyers !== []) {
            return $this->buyers;
        }
        $owner = ['agency_id' => $this->agency->id, 'owner_user_id' => null];
        $contacts = app(Contacts::class);
        $buyers = [];
        foreach ([
            'mia' => ['Mia Lopez', 'mia@buyer.soldly.test', '0412 555 101'],
            'liam' => ['Liam Nguyen', 'liam.nguyen@example.com', '0412 555 102'],
            'olivia' => ['Olivia Smith', 'olivia.smith@example.com', '0412 555 103'],
            'noah' => ['Noah Williams', 'noah.w@example.com', '0412 555 104'],
            'ava' => ['Ava Brown', 'ava.brown@example.com', '0412 555 105'],
            'jack' => ['Jack Taylor', 'jack.taylor@example.com', '0412 555 106'],
            'chloe' => ['Chloe Martin', 'chloe.martin@example.com', '0412 555 107'],
            'ethan' => ['Ethan Wilson', 'ethan.wilson@example.com', '0412 555 108'],
            'priya' => ['Priya Sharma', 'priya.sharma@example.com', '0412 555 109'],
            'lucas' => ['Lucas Anderson', 'lucas.a@example.com', '0412 555 110'],
        ] as $key => [$name, $email, $phone]) {
            $buyers[$key] = $contacts->match($owner, $name, $email, $phone, 'open home');
        }

        return $this->buyers = $buyers;
    }

    /** @param  array<string, Listing>  $l */
    private function inspections(array $l): void
    {
        $inspections = app(Inspections::class);
        $b = $this->buyers();
        $tz = 'Australia/Brisbane';
        // Last Saturday's open homes, with check-ins and feedback.
        $lastSat = now($tz)->previous('Saturday')->setTime(10, 0);
        foreach ([['fig', 'sam', 0], ['banksia', 'sam', 1], ['ocean', 'aisha', 2], ['elm', null, 3]] as [$key, $host, $slot]) {
            $start = $lastSat->copy()->addMinutes(45 * $slot)->utc();
            $inspection = Inspection::query()->firstOrCreate(['listing_id' => $l[$key]->id, 'starts_at' => $start],
                ['type' => InspectionType::OpenHome, 'ends_at' => $start->copy()->addMinutes(30), 'host_user_id' => $host !== null ? $this->people[$host]->id : null]);
            $visitors = array_slice(array_keys($b), $slot, 6);
            foreach ($visitors as $n => $who) {
                $this->at($start->copy()->addMinutes(3 + $n * 3), function () use ($inspections, $inspection, $b, $who, $n) {
                    $attendance = $inspections->checkIn($inspection, ['name' => $b[$who]->displayName(), 'email' => $b[$who]->email, 'phone' => $b[$who]->mobile, 'share_with_seller' => true], 'kiosk');
                    $attendance->forceFill(['interest' => ['hot', 'warm', 'warm', 'cold', 'hot', 'warm'][$n] ?? 'warm'])->save();
                    if ($n < 4) {
                        $inspections->feedback($attendance, [
                            'opinion' => ['love', 'like', 'like', 'not_for_me'][$n],
                            'price' => ['about_right', 'too_high', 'about_right', null][$n],
                            'comments' => ['Love the kitchen. What would the vendor take?', 'Great home, a bit over our budget.', 'Would like a second look with my partner.', null][$n],
                            'wants_contract' => $n === 0,
                        ]);
                    }
                });
            }
        }
        // Today's and this Saturday's open homes, with bookings.
        $today = now($tz)->setTime(16, 30);
        if ($today->isPast()) {
            // Late in the day (the nightly rebuild runs at 3am): two hours from now, but never at night (story test, 29 Dec 2026).
            $today = now($tz)->addHours(2)->startOfHour();
            if ($today->hour < 9 || $today->hour >= 19) {
                $today = ($today->hour >= 19 ? $today->addDay() : $today)->setTime(10, 0);
            }
        }
        $plans = [['fig', 'sam', $today], ['station', 'aisha', $today->copy()->addMinutes(60)], ['bay', 'sam', now($tz)->next('Saturday')->setTime(9, 30)],
            ['fig', 'sam', now($tz)->next('Saturday')->setTime(10, 30)], ['ocean', 'aisha', now($tz)->next('Saturday')->setTime(11, 30)], ['coral', 'ben', now($tz)->next('Saturday')->setTime(13, 0)]];
        foreach ($plans as $n => [$key, $host, $at]) {
            $start = $at->copy()->utc();
            $inspection = Inspection::query()->where('listing_id', $l[$key]->id)->where('starts_at', $start)->first()
                ?? $inspections->schedule($l[$key], ['starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(30), 'type' => InspectionType::OpenHome], $this->people[$host]);
            $inspection->forceFill(['host_user_id' => $this->people[$host]->id])->save();
            foreach (array_slice(array_keys($b), $n, 4) as $who) {
                rescue(fn () => $inspections->book($inspection, ['name' => $b[$who]->displayName(), 'email' => $b[$who]->email, 'phone' => $b[$who]->mobile], 'web', $b[$who]), null, false);
            }
        }
    }

    /** @param  array<string, Listing>  $l */
    private function conversations(array $l): void
    {
        $inbox = app(Inbox::class);
        $b = $this->buyers();
        $owner = ['agency_id' => $this->agency->id, 'owner_user_id' => null];
        $threads = [
            ['fig', 'liam', 'email', 'Hi Sam, is the pool solar heated? And would the vendor consider an early settlement?', 95, null],
            ['bay', 'olivia', 'sms', 'Hi, what are the strata fees per quarter for 3/22 Bay Rd?', 40, null],
            ['station', 'noah', 'whatsapp', 'Hello! Is the unit still available? I am a first home buyer, pre-approved.', 180, 'Hi Noah, yes it is. The next open home is today at 5:30pm, or I can show you privately tomorrow. Aisha'],
            ['ocean', 'priya', 'email', 'Could you send me the contract and the building and pest report for 31 Ocean Parade?', 300, null],
            ['banksia', 'ethan', 'sms', 'Thanks for the inspection on Saturday. We are keen. What price would get it done?', 20, null],
            ['coral', 'chloe', 'email', 'Is the backyard big enough for a pool? We have two kids and a dog.', 1500, 'Hi Chloe, the backyard is about 300 square metres, so there is plenty of room. Ben'],
        ];
        foreach ($threads as [$key, $who, $channel, $text, $minutesAgo, $reply]) {
            $this->at(now()->subMinutes($minutesAgo), function () use ($inbox, $owner, $b, $who, $l, $key, $channel, $text) {
                $conversation = $inbox->conversationFor($owner, $b[$who], $l[$key], $channel === 'email' ? 'storefront' : $channel);
                $conversation->forceFill(['assigned_to' => $l[$key]->lead_agent_id])->save();
                if ($channel === 'whatsapp') {
                    $b[$who]->forceFill(['whatsapp_last_inbound_at' => now()])->save(); // set by Twilio's webhook on the live site
                }
                $inbox->receive($conversation, $text, $channel, 'contact', [], null, notify: false);
            });
            if ($reply !== null) {
                $this->at(now()->subMinutes(max(1, $minutesAgo - 12)), function () use ($inbox, $l, $key, $b, $who, $reply) {
                    $conversation = Conversation::query()->where('contact_id', $b[$who]->id)->where('listing_id', $l[$key]->id)->firstOrFail();
                    $inbox->reply($conversation, User::query()->findOrFail($l[$key]->lead_agent_id), $reply);
                });
            }
        }
        foreach ([['ocean', 'Lucas Anderson', 'lucas.a@example.com', EnquirySource::RealEstateComAu, 'Is the auction going ahead or would the owners sell before?', 55],
            ['fig', 'Ava Brown', 'ava.brown@example.com', EnquirySource::Domain, 'Can we book a private inspection on Thursday evening?', 130]] as [$key, $name, $email, $source, $message, $minutes]) {
            $this->at(now()->subMinutes($minutes), function () use ($l, $key, $name, $email, $source, $message, $inbox) {
                $enquiry = Enquiry::acrossAgencies()->firstOrCreate(['listing_id' => $l[$key]->id, 'email' => $email], [
                    'agency_id' => $this->agency->id, 'assigned_to' => $l[$key]->lead_agent_id, 'source' => $source, 'status' => EnquiryStatus::New,
                    'name' => $name, 'message' => $message, 'received_at' => now(),
                ]);
                $inbox->fromEnquiry($enquiry, $l[$key]);
            });
        }
    }

    // ---- Offers and sales ---------------------------------------------------------------------------

    /** @param  array<string, Listing>  $l */
    private function offers(array $l): void
    {
        $offers = app(Offers::class);
        $room = app(OfferRoom::class);
        $sales = app(Sales::class);
        $b = $this->buyers();
        $buyer = fn (string $who) => ['name' => $b[$who]->displayName(), 'email' => $b[$who]->email, 'phone' => $b[$who]->mobile];
        $finance = [['type' => 'finance', 'days' => 14], ['type' => 'building_pest', 'days' => 7]];

        // 9 Fig Tree Lane: three competing offers, waiting for the agent and vendor.
        $this->at(now()->subDays(2)->setTime(19, 10), fn () => $offers->submit($l['fig'], ['price' => 1180000, 'deposit' => 59000, 'settlement_days' => 60, 'conditions' => $finance, 'message' => 'We love the home and can be flexible on settlement.'], $buyer('liam'), 'web', null, true));
        $this->at(now()->subDay()->setTime(9, 25), fn () => $offers->submit($l['fig'], ['price' => 1215000, 'deposit' => 121500, 'settlement_days' => 42, 'conditions' => [['type' => 'building_pest', 'days' => 5]]], $buyer('olivia'), 'web', null, true));
        $this->at(now()->subHours(3), fn () => $offers->submit($l['fig'], ['price' => 1200000, 'deposit' => 60000, 'settlement_days' => 30, 'conditions' => []], $buyer('jack'), 'web', null, true));

        // 15 Banksia Crescent: accepted, sale in progress with conditions.
        $banksia = $this->at(now()->subDays(9), fn () => $offers->submit($l['banksia'], ['price' => 915000, 'deposit' => 45750, 'settlement_days' => 45, 'conditions' => $finance], $buyer('ethan'), 'web', null, true));
        $this->at(now()->subDays(8), fn () => $room->accept($banksia, 'agent', $this->people['sam']));
        $sale = $this->at(now()->subDays(8), fn () => $sales->open($banksia));
        foreach (['contract_signed' => 7, 'deposit_paid' => 5, 'building_pest' => 2] as $key => $daysAgo) {
            rescue(fn () => $this->at(now()->subDays($daysAgo), fn () => $sales->update($sale, $key, ['done' => true], 'Sam Reid', 'agent', $this->people['sam'])), null, false);
        }

        // 2 Coral Street: unconditional, settling next week.
        $coral = $this->at(now()->subDays(30), fn () => $offers->submit($l['coral'], ['price' => 1040000, 'deposit' => 104000, 'settlement_days' => 37, 'conditions' => []], $buyer('chloe'), 'web', null, true));
        $this->at(now()->subDays(29), fn () => $room->accept($coral, 'agent', $this->people['ben']));
        $coralSale = $this->at(now()->subDays(29), fn () => $sales->open($coral)); // the sale opens after commit on the live site; seeding runs in a transaction
        $this->at(now()->subDays(22), fn () => $sales->unconditional($coralSale, $this->people['ben']));

        // 47 Kingfisher Drive: settled last month.
        $king = $this->at(now()->subDays(70), fn () => $offers->submit($l['kingfisher'], ['price' => 962000, 'deposit' => 96200, 'settlement_days' => 42, 'conditions' => []], $buyer('noah'), 'web', null, true));
        $this->at(now()->subDays(69), fn () => $room->accept($king, 'agent', $this->people['aisha']));
        $kingSale = $this->at(now()->subDays(69), fn () => $sales->open($king));
        $this->at(now()->subDays(60), fn () => $sales->unconditional($kingSale, $this->people['aisha']));
        $this->at(now()->subDays(20), fn () => $sales->settled($kingSale, now(), $this->people['aisha']));

        // 7 Elm Court (private seller Kate): two offers and a best-and-final round closing tomorrow.
        $this->at(now()->subDays(3), fn () => $offers->submit($l['elm'], ['price' => 1150000, 'deposit' => 57500, 'settlement_days' => 60, 'conditions' => $finance], $buyer('mia'), 'web', null, true));
        $this->at(now()->subDays(2), fn () => $offers->submit($l['elm'], ['price' => 1170000, 'deposit' => 117000, 'settlement_days' => 45, 'conditions' => [['type' => 'building_pest', 'days' => 7]]], $buyer('priya'), 'web', null, true));
        $l['elm']->forceFill(['status' => ListingStatus::Active])->save();
        rescue(fn () => $room->startRound($l['elm'], now('Australia/Brisbane')->addDay()->setTime(17, 0)->utc(), false, 'Thanks for your offers. Please send your best and final offer by 5pm tomorrow.', $this->people['kate']), null, false);
    }

    // ---- The seller pipeline, tasks and earnings --------------------------------------------------

    private function pipeline(): void
    {
        $pipeline = app(Pipeline::class);
        $deals = [
            ['Kim and Lee Park', '12 Wren Street, Hillcrest', 'new', 'sam', 'Website appraisal request', 1, 980000],
            ['Daniel Ross', '3 Pelican Way, Bayview', 'appraisal_booked', 'sam', 'Referral from Kingfisher Drive buyers', 6, 1350000],
            ['Helen and Mark Ito', '88 Hill Road, Hillcrest', 'appraised', 'aisha', 'Letterbox drop', 12, 1100000],
            ['Sophie Turner', '5/2 Quay Street, Northbank', 'proposal_sent', 'aisha', 'Past client', 15, 760000],
            ['Robert Gray', '21 Sandpiper Close, Seaview', 'authority_signed', 'ben', 'Open home visitor', 21, 1450000],
            ['Anna Kowalski', '7 Acacia Court, Parkside', 'lost', 'ben', 'Website appraisal request', 40, 880000],
        ];
        foreach ($deals as [$name, $address, $stage, $agent, $source, $daysAgo, $price]) {
            $deal = $this->at(now()->subDays($daysAgo), fn () => PipelineDeal::query()->firstOrCreate(['agency_id' => $this->agency->id, 'address' => $address], [
                'agent_id' => $this->people[$agent]->id, 'office_id' => $this->office->id, 'name' => $name, 'email' => Str::slug($name, '.').'@example.com', 'phone' => '0413 555 '.random_int(100, 999),
                'source' => $source === 'Website appraisal request' ? 'appraisal_request' : 'manual', // matches what the prospect said (Sprint 24.1)
                'stage' => 'new', 'expected_price' => $price, 'commission_percent' => 2.2, 'message' => $source,
            ]));
            $this->at(now()->subDays($daysAgo), fn () => $pipeline->activity($deal, $this->people[$agent], 'note', "New prospect: {$source}."));
            if ($stage === 'appraisal_booked') {
                $at = now('Australia/Brisbane')->setTime(14, 0);
                Appraisal::query()->firstOrCreate(['pipeline_deal_id' => $deal->id], ['agent_id' => $this->people[$agent]->id, 'starts_at' => ($at->isPast() ? $at->addDay() : $at)->utc(), 'minutes' => 45, 'location' => $address]);
            }
            if ($stage !== 'new') {
                $this->at(now()->subDays(max(0, $daysAgo - 3)), fn () => $pipeline->move($deal, $stage, $this->people[$agent], $stage === 'lost' ? 'Chose another agency' : null));
                $this->at(now()->subDays(max(0, $daysAgo - 3)), fn () => $pipeline->activity($deal, $this->people[$agent], 'call', match ($stage) {
                    'appraised' => 'Walked through the home. Owners want to list in the new year; sent the appraisal.',
                    'proposal_sent' => 'Sent the listing proposal with the marketing plan.',
                    'authority_signed' => 'Authority signed. Photos booked for Monday.',
                    'lost' => 'Owners went with another agency on fees.',
                    default => 'Called to confirm the appraisal time.',
                }));
            }
            $deal->forceFill(['next_action' => match ($stage) {
                'new' => 'Call to book an appraisal', 'appraisal_booked' => 'Prepare comparable sales', 'appraised' => 'Follow up the appraisal',
                'proposal_sent' => 'Chase the signed authority', 'authority_signed' => 'Book photos and copywriting', default => null,
            }, 'next_action_at' => now()->addDay()])->save();
        }
    }

    /** @param  array<string, Listing>  $l */
    private function tasks(array $l): void
    {
        $tasks = app(Tasks::class);
        $tz = 'Australia/Sydney'; // Tasks reads due times as Sydney time; Brisbane's date lags by an hour in summer
        foreach ([
            ['sam', 'Call Liam about his offer on Fig Tree Lane', now($tz)->setTime(9, 30), 'listing', $l['fig']->id, null],
            ['sam', 'Send vendor report to the Fig Tree Lane owners', now($tz)->setTime(15, 0), 'listing', $l['fig']->id, 'weekly'],
            ['sam', 'Chase finance approval for Banksia Crescent', now($tz)->subDay()->setTime(11, 0), 'listing', $l['banksia']->id, null],
            ['sam', 'Order signboard for Bay Road', now($tz)->addDays(2)->setTime(10, 0), 'listing', $l['bay']->id, null],
            ['aisha', 'Confirm auctioneer for Ocean Parade', now($tz)->setTime(12, 0), 'listing', $l['ocean']->id, null],
            ['aisha', 'Send contract to Priya Sharma', now($tz)->setTime(10, 0), null, null, null],
            ['ben', 'Book settlement key handover for Coral Street', now($tz)->addDays(5)->setTime(9, 0), 'listing', $l['coral']->id, null],
        ] as [$who, $title, $due, $type, $id, $repeat]) {
            $tasks->create($this->agency->id, $this->people[$who], ['title' => $title, 'due_at' => $due->format('Y-m-d H:i'), 'about_type' => $type, 'about_id' => $id, 'repeat' => $repeat]);
        }
    }

    private function earnings(): void
    {
        foreach (['sam' => 50, 'aisha' => 55, 'ben' => 45] as $who => $percent) {
            CommissionSplit::query()->firstOrCreate(['agency_id' => $this->agency->id, 'user_id' => $this->people[$who]->id], ['percent' => $percent, 'from_date' => now()->startOfYear(), 'set_by' => $this->people['jess']->id]);
        }
    }

    // ---- CRM, copilot and the buyer ----------------------------------------------------------------

    private function crm(): void
    {
        $connection = CrmConnection::query()->firstOrCreate(['agency_id' => $this->agency->id, 'crm' => 'vaultre'], [
            'uuid' => (string) Str::uuid(), 'status' => 'active', 'credentials' => ['token' => 'demo-sandbox'], 'account_name' => 'Northbank Property (VaultRE sandbox)',
            'remote_account_id' => 'demo-1001', 'directions' => CrmConnection::DEFAULT_DIRECTIONS, 'connected_by' => $this->people['jess']->id,
            'first_sync_at' => now()->subDays(6), 'last_success_at' => now()->subMinutes(4),
        ]);
        $sync = app(CrmSync::class);
        foreach ([
            ['out', 'contact', 'Liam Nguyen', 'Added to VaultRE from his offer on 9 Fig Tree Lane.', 110],
            ['in', 'contact', 'Olivia Smith', 'Updated in SoldSolo: mobile.', 75],
            ['out', 'note', 'Open home at 9 Fig Tree Lane', 'Added to VaultRE: 6 people checked in, with their feedback.', 60],
            ['out', 'listing', '22 Bay Road, Northbank', 'Updated in VaultRE: price.', 30],
            ['in', 'contact', 'Jack Taylor', 'Updated in SoldSolo: email. Both values are kept; check which is right.', 8],
        ] as [$direction, $type, $label, $message, $minutes]) {
            $this->at(now()->subMinutes($minutes), fn () => $sync->log($connection, $direction, $type, null, 'vr-'.random_int(10000, 99999), $label, null, 'done', $message));
        }
        $jack = Contact::query()->where('agency_id', $this->agency->id)->where('email', 'jack.taylor@example.com')->first();
        if ($jack !== null) {
            $link = CrmLink::query()->firstOrCreate(['crm_connection_id' => $connection->id, 'local_type' => 'contact', 'local_id' => $jack->id],
                ['remote_type' => 'contact', 'remote_id' => 'vr-20417', 'local_values' => ['email' => 'jack.taylor@example.com'], 'remote_values' => ['email' => 'jack.t@example.net'], 'synced_at' => now()->subMinutes(8)]);
            CrmConflict::query()->firstOrCreate(['crm_connection_id' => $connection->id, 'crm_link_id' => $link->id, 'field' => 'email'],
                ['local_value' => 'jack.taylor@example.com', 'remote_value' => 'jack.t@example.net', 'kept' => 'remote']);
        }
    }

    /** Most demo buyers agreed to hear from the agency at an open home, so campaigns have an audience. */
    private function marketingConsent(): void
    {
        $contacts = Contact::query()->withoutGlobalScopes()->where('agency_id', $this->agency->id)->whereNull('owner_user_id')->whereNotNull('email')->orderBy('id')->get();
        foreach ($contacts->filter(fn (Contact $c, int $i) => $i % 4 !== 3) as $contact) {
            app(Contacts::class)->giveConsent($contact, 'open home check-in', null, (string) config('consent.marketing.version'));
        }
    }

    private function copilot(): void
    {
        foreach ([['sam', 'draft', 14, 'used'], ['sam', 'draft', 11, 'edited'], ['sam', 'follow_ups', 9, 'used'], ['sam', 'notes', 6, 'used'], ['sam', 'search', 5, null],
            ['aisha', 'draft', 13, 'used'], ['aisha', 'offers', 4, 'used'], ['aisha', 'ask', 2, null], ['ben', 'draft', 3, 'discarded']] as [$who, $feature, $daysAgo, $outcome]) {
            $this->at(now()->subDays($daysAgo)->setTime(9, 15), fn () => CopilotRequest::query()->create([
                'agency_id' => $this->agency->id, 'user_id' => $this->people[$who]->id, 'feature' => $feature, 'status' => 'done', 'counted' => ! in_array($feature, ['search', 'brief'], true),
                'model' => 'demo-sample', 'input_tokens' => 900, 'output_tokens' => 220, 'sources' => [], 'outcome' => $outcome, 'answer' => 'Sample copilot answer from the demo.',
            ]));
        }
    }

    /** @param  array<string, Listing>  $l */
    private function buyer(array $l): void
    {
        foreach (['kate', 'raj', 'grace', 'mia'] as $who) {
            $this->people[$who]->forceFill(['phone' => '+6141255'.random_int(1000, 9999)])->save();
        }
        $elmOpen = Inspection::query()->where('listing_id', $l['elm']->id)->where('starts_at', '>', now())->orderBy('starts_at')->first();
        if ($elmOpen !== null) {
            foreach (['olivia', 'noah', 'lucas'] as $who) {
                $b = $this->buyers()[$who];
                rescue(fn () => app(Inspections::class)->book($elmOpen, ['name' => $b->displayName(), 'email' => $b->email, 'phone' => $b->mobile], 'web', $b), null, false);
            }
        }
        foreach (['fig' => 'Love the pool. Check the school catchment.', 'ocean' => 'Auction in three weeks.', 'elm' => 'Made an offer.'] as $key => $note) {
            SavedHome::query()->firstOrCreate(['user_id' => $this->people['mia']->id, 'listing_id' => $l[$key]->id], ['note' => $note, 'notify' => true]);
        }
    }
}
