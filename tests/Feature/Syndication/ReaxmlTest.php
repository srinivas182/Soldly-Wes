<?php

namespace Tests\Feature\Syndication;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\PortalSelection;
use App\Domain\Syndication\PortalStatus;
use App\Domain\Syndication\Reaxml\PortalChecks;
use App\Domain\Syndication\Reaxml\ReaxmlExporter;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ReaxmlTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.house' => 'homes.soldly.test']);
        $this->seed(PortalSeeder::class);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'phone' => '02 9999 0000', 'email' => 'sales@harbour.test']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        foreach (Portal::query()->where('directory_status', 'ready')->get() as $portal) {
            AgencyPortalAccount::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'portal_id' => $portal->id, 'portal_agency_id' => 'HARB01', 'status' => 'connected']);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = []): Listing
    {
        $listing = Listing::factory()->create([
            'agency_id' => $this->agency->id, 'seller_id' => null, 'status' => ListingStatus::Active, 'listing_type' => ListingType::Sale,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'unit_number' => null, 'street_number' => '12', 'street_name' => 'Harbour St',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'display_street_address' => true,
            'headline' => 'Sunny home', 'description' => 'Three bedrooms close to the beach, with a north-facing deck.',
            'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 2, 'garages' => 1, 'carports' => null, 'land_area' => 650, 'land_area_unit' => 'sqm',
            'price_mode' => 'exact', 'price_min' => 1500000, 'price_max' => null, 'show_price' => true, 'sale_method' => SaleMethod::PrivateTreaty,
            'features' => ['dishwasher', 'swimming_pool', 'solar_panels'], ...$attributes,
        ]);
        ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => 'p.jpg', 'variant_paths' => ['large' => 'p-l.jpg'], 'position' => 1, 'is_hero' => true, 'checks' => []]);

        return $listing;
    }

    private function xpath(string $xml): DOMXPath
    {
        $doc = new DOMDocument;
        $this->assertTrue($doc->loadXML($xml));

        return new DOMXPath($doc);
    }

    public function test_a_residential_sale_follows_the_mapping(): void
    {
        $seller = User::factory()->create(['email' => 'kate@example.test', 'phone' => '0412 345 678']);
        $listing = $this->listing(['seller_id' => $seller->id]);
        $xml = app(ReaxmlExporter::class)->document([$listing], 'HARB01');
        $x = $this->xpath($xml);

        $this->assertStringContainsString('<!DOCTYPE propertyList SYSTEM "http://reaxml.realestate.com.au/propertyList.dtd">', $xml);
        $this->assertSame('current', $x->evaluate('string(/propertyList/residential/@status)'));
        $this->assertSame('HARB01', $x->evaluate('string(//agentID)'));
        $this->assertSame($listing->public_id, $x->evaluate('string(//uniqueID)'));
        $this->assertSame('1500000', $x->evaluate('string(//price)'));
        $this->assertSame('yes', $x->evaluate('string(//price/@display)'));
        $this->assertSame('$1,500,000', $x->evaluate('string(//priceView)'));
        $this->assertSame('12', $x->evaluate('string(//address/streetNumber)'));
        $this->assertSame('House', $x->evaluate('string(//category/@name)'));
        $this->assertSame('3', $x->evaluate('string(//features/bedrooms)'));
        $this->assertSame('1', $x->evaluate('string(//features/openSpaces)'));
        $this->assertSame('yes', $x->evaluate('string(//features/poolInGround)'));
        $this->assertSame('yes', $x->evaluate('string(//ecoFriendly/solarPanels)'));
        $this->assertSame('650', $x->evaluate('string(//landDetails/area)'));
        $this->assertSame('m', $x->evaluate('string(//objects/img/@id)'));
        $this->assertStringStartsWith('http://harbour.stores.soldly.test/listing-photos/', $x->evaluate('string(//objects/img/@url)'));
        // A private sale names the agency, never the seller.
        $this->assertSame('Harbour Realty', $x->evaluate('string(//listingAgent/name)'));
        $this->assertStringNotContainsString('kate@example.test', $xml);
        $this->assertStringNotContainsString('0412', $xml);
    }

    public function test_the_accessibility_sentence_goes_to_the_portals_sprint_71_1(): void
    {
        // realestate.com.au's accessibility filters search the description, so the chosen items are written into it.
        $exporter = app(ReaxmlExporter::class);
        $x = $this->xpath($exporter->document([$this->listing([
            'features' => ['dishwasher', 'one_storey', 'step_free_entry', 'wide_doorways', 'ramped_access', 'split_system'],
            'accessibility_details' => 'Doorways 900 mm; the ramp is 1 in 14',
        ])], null));
        $description = $x->evaluate('string(//residential/description)');
        $this->assertStringStartsWith('Three bedrooms close to the beach', $description);
        $this->assertStringContainsString('Accessibility: single storey, step-free entry, wide doorways and ramp access. Doorways 900 mm; the ramp is 1 in 14.', $description);
        $this->assertSame('yes', $x->evaluate('string(//residential/features/splitSystemAirCon)'));

        // No accessibility items: the description is the seller's text alone.
        $plain = $this->xpath($exporter->document([$this->listing()], null));
        $this->assertSame('Three bedrooms close to the beach, with a north-facing deck.', $plain->evaluate('string(//residential/description)'));
    }

    public function test_hidden_details_rentals_land_commercial_and_status(): void
    {
        $exporter = app(ReaxmlExporter::class);

        $hidden = $this->xpath($exporter->document([$this->listing(['display_street_address' => false, 'price_mode' => 'hidden', 'show_price' => false, 'status' => ListingStatus::UnderOffer])], null));
        $this->assertSame('no', $hidden->evaluate('string(//address/@display)'));
        $this->assertSame('no', $hidden->evaluate('string(//price/@display)'));
        $this->assertSame('Contact agent', $hidden->evaluate('string(//priceView)'));
        $this->assertSame('yes', $hidden->evaluate('string(//underOffer/@value)'));

        $rental = $this->xpath($exporter->document([$this->listing(['listing_type' => ListingType::Rental, 'rent_per_week' => 750, 'bond' => 3000])], null));
        $this->assertSame('750', $rental->evaluate('string(/propertyList/rental/rent)'));
        $this->assertSame('weekly', $rental->evaluate('string(//rent/@period)'));

        $land = $this->xpath($exporter->document([$this->listing(['category' => PropertyCategory::Land, 'property_type' => 'residential_land', 'bedrooms' => null])], null));
        $this->assertSame('Residential', $land->evaluate('string(/propertyList/land/landCategory/@name)'));
        $this->assertSame(0, $land->query('//features')->length);

        $office = $this->xpath($exporter->document([$this->listing(['category' => PropertyCategory::Commercial, 'property_type' => 'office', 'listing_type' => ListingType::Rental, 'rent_per_week' => 2000])], null));
        $this->assertSame('lease', $office->evaluate('string(/propertyList/commercial/commercialListingType/@value)'));
        $this->assertSame('Offices', $office->evaluate('string(//commercialCategory/@name)'));

        $sold = $this->xpath($exporter->document([$this->listing(['status' => ListingStatus::Sold, 'sold_price' => 1450000, 'sold_price_disclosed' => false, 'sold_at' => now()])], null));
        $this->assertSame('sold', $sold->evaluate('string(/propertyList/residential/@status)'));
        $this->assertSame('no', $sold->evaluate('string(//soldDetails/soldPrice/@display)'));

        $gone = $this->xpath($exporter->document([$this->listing(['status' => ListingStatus::Withdrawn, 'reaxml_unique_id' => 'MANTIS-77'])], null));
        $this->assertSame('withdrawn', $gone->evaluate('string(/propertyList/residential/@status)'));
        $this->assertSame('MANTIS-77', $gone->evaluate('string(//uniqueID)')); // kept from an import
        $this->assertSame(0, $gone->query('//headline')->length);
    }

    public function test_portal_checks_explain_problems_with_a_fix(): void
    {
        $rea = Portal::query()->where('key', 'rea')->sole();
        $checks = app(PortalChecks::class);
        $this->assertSame([], $checks->for($this->listing(), $rea));

        $bad = $this->listing(['street_number' => null, 'price_min' => null, 'headline' => '', 'description' => 'Short.']);
        $bad->media()->delete();
        ListingMedia::query()->create(['listing_id' => $bad->id, 'type' => MediaType::FloorPlan, 'path' => 'plan.pdf', 'mime_type' => 'application/pdf', 'position' => 1]);
        $problems = collect($checks->for($bad, $rea))->keyBy('key');

        $this->assertSame(['photos', 'pdf_floor_plan', 'street_number', 'price', 'headline', 'description'], $problems->keys()->all());
        $this->assertSame('photos', $problems['photos']['fix']);
        $this->assertFalse($problems['pdf_floor_plan']['blocks']); // sent anyway, without the plan
        $this->assertStringContainsString('realestate.com.au needs a price', $problems['price']['message']);

        $other = Agency::factory()->create();
        $this->assertSame(['not_connected'], collect($checks->for($this->listing(['agency_id' => $other->id]), $rea))->pluck('key')->all());

        $unverified = Agency::factory()->pending()->create();
        $problems = collect($checks->for($this->listing(['agency_id' => $unverified->id]), $rea))->pluck('key')->all();
        $this->assertSame(['licence'], $problems);
    }

    public function test_listings_go_to_the_portals_that_suit_them(): void
    {
        $status = app(PortalStatus::class);
        $keys = fn (Listing $l) => array_map(fn (Portal $p) => $p->key, $status->defaults($l));

        $this->assertSame(['rea', 'domain', 'allhomes', 'homely', 'view'], $keys($this->listing()));
        $this->assertSame(['rea', 'domain', 'allhomes', 'homely', 'view', 'reiwa'], $keys($this->listing(['state' => 'WA', 'postcode' => '6000'])));
        $this->assertSame(['realcommercial', 'commercialrealestate'], $keys($this->listing(['category' => PropertyCategory::Commercial, 'property_type' => 'retail'])));

        // Approving creates the portal choices; the approver's ticks win, unsuitable ones are skipped.
        $listing = $this->listing();
        app(PortalSelection::class)->ensure($listing, ['rea', 'realcommercial', 'homely']);
        $this->assertSame(['homely', 'rea'], ListingPortalState::query()->where('listing_id', $listing->id)->with('portal')->get()->map(fn ($s) => $s->portal->key)->sort()->values()->all());
        $this->assertSame(PortalListingStatus::Queued, ListingPortalState::query()->where('listing_id', $listing->id)->first()?->status);
    }

    public function test_the_studio_and_seller_home_show_the_live_status(): void
    {
        $principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $listing = $this->listing(['price_min' => null]);
        app(PortalSelection::class)->ensure($listing);
        ListingPortalState::query()->where('listing_id', $listing->id)->whereHas('portal', fn ($q) => $q->where('key', 'domain'))
            ->update(['status' => 'rejected', 'last_error' => 'Suburb not recognised']);

        $this->actingAs($principal)->get("/agency/listings/{$listing->public_id}/edit")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listing.portals.0.key', 'rea')
            ->where('listing.portals.0.status', 'rejected')
            ->where('listing.portals.0.label', 'Needs a fix')
            ->where('listing.portals.0.problems.0.key', 'price')
            ->where('listing.portals.1.problems.1.message', 'Domain said: Suburb not recognised'));
    }

    public function test_the_pull_feed_serves_selected_listings_by_secret_address(): void
    {
        $homely = Portal::query()->where('key', 'homely')->sole();
        $account = AgencyPortalAccount::query()->withoutGlobalScopes()->where('portal_id', $homely->id)->sole();
        $account->update(['portal_agency_id' => 'H-55']);
        $token = $account->rotateFeedToken();

        $live = $this->listing();
        $notSelected = $this->listing();
        $broken = $this->listing(['headline' => null]);
        $sold = $this->listing(['status' => ListingStatus::Sold, 'sold_at' => now()]);
        foreach ([$live, $broken, $sold] as $l) {
            ListingPortalState::query()->create(['listing_id' => $l->id, 'portal_id' => $homely->id, 'status' => PortalListingStatus::Queued]);
        }
        ListingPortalState::query()->create(['listing_id' => $notSelected->id, 'portal_id' => $homely->id, 'status' => PortalListingStatus::NotSelected]);

        $response = $this->get("/feeds/reaxml/{$token}.xml")->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $x = $this->xpath((string) $response->getContent());
        $ids = array_map(fn ($n) => $n->textContent, iterator_to_array($x->query('//uniqueID')));
        sort($ids);
        $expected = [$live->public_id, $sold->public_id];
        sort($expected);
        $this->assertSame($expected, $ids); // the broken one waits for its fix
        $this->assertSame('H-55', $x->evaluate('string(//agentID)'));
        $this->assertSame('live', DB::table('listing_portal_states')->where('listing_id', $live->id)->value('status'));

        $account->rotateFeedToken();
        $this->get("/feeds/reaxml/{$token}.xml")->assertNotFound();
    }
}
