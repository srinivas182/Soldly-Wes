<?php

namespace Tests\Feature\Listing;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Import\ListingImport;
use App\Domain\Listing\Import\ListingImportItem;
use App\Domain\Listing\Import\ReaxmlParser;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use Tests\TestCase;

class SwitchToSoldlyTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        Storage::fake('local');
        Storage::fake(config('filesystems.media_disk', 'public'));
        Notification::fake();
        Http::preventStrayRequests();
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => $host === 'intranet.oldcrm.com.au' ? ['10.1.1.1'] : ['93.184.216.34']));
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent', 'email' => 'sam@harbour.com.au']);
    }

    private function jpeg(int $w = 2000, int $h = 1400): string
    {
        $img = imagecreatetruecolor($w, $h);
        for ($i = 0; $i < 40; $i++) {
            imagefilledrectangle($img, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), (int) imagecolorallocate($img, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }
        ob_start();
        imagejpeg($img, null, 85);

        return (string) ob_get_clean();
    }

    private function xml(string $headline = 'Sunny family home'): string
    {
        return <<<XML
<?xml version="1.0" encoding="utf-8"?>
<propertyList date="2026-12-09-10:00:00" username="HARB01">
  <residential modTime="2026-12-01-10:00:00" status="current">
    <agentID>HARB01</agentID>
    <uniqueID>OLD-1</uniqueID>
    <listingAgent id="1"><name>Sam Agent</name><telephone type="BH">0299990000</telephone><email>Sam@Harbour.com.au</email></listingAgent>
    <priceView>Offers over \$1,450,000</priceView>
    <price display="yes">1450000</price>
    <address display="yes"><subNumber></subNumber><streetNumber>12</streetNumber><street>Harbour St</street><suburb display="yes">Manly</suburb><state>NSW</state><postcode>2095</postcode><country>AUS</country></address>
    <category name="House"/>
    <headline>{$headline}</headline>
    <description>Three bedrooms close to the beach, with a north-facing deck.</description>
    <features><bedrooms>3</bedrooms><bathrooms>2</bathrooms><garages>1</garages><carports>1</carports><airConditioning>yes</airConditioning><poolInGround>1</poolInGround></features>
    <ecoFriendly><solarPanels>yes</solarPanels></ecoFriendly>
    <landDetails><area unit="squareMeter">612</area></landDetails>
    <auction date="2026-12-20-10:30:00"/>
    <images><img id="m" url="https://photos.oldcrm.com.au/1.jpg"/><img id="a" url="https://photos.oldcrm.com.au/2.jpg"/><img id="b" url="https://photos.oldcrm.com.au/missing.jpg"/></images>
    <objects><floorplan id="1" url="https://intranet.oldcrm.com.au/plan.jpg"/></objects>
  </residential>
  <rental modTime="2026-12-01-10:00:00" status="current">
    <uniqueID>OLD-2</uniqueID>
    <listingAgent id="1"><name>Pat Former</name><email>pat@oldagency.com.au</email></listingAgent>
    <rent period="month" display="yes">2600</rent>
    <bond>2400</bond>
    <address display="no"><streetNumber>4</streetNumber><street>Beach Rd</street><suburb>Dee Why</suburb><state>NSW</state><postcode>2099</postcode></address>
    <category name="Apartment"/>
    <headline>Ocean views</headline>
    <description>Two bedrooms.</description>
    <features><bedrooms>2</bedrooms><bathrooms>1</bathrooms></features>
  </rental>
  <land status="current">
    <uniqueID>OLD-3</uniqueID>
    <price display="no">500000</price>
    <address><street>Long Rd</street><suburb>Mudgee</suburb><state>NSW</state><postcode>2850</postcode></address>
    <landCategory name="Residential"/>
    <headline>Big block</headline>
    <landDetails><area unit="hectare">2.5</area></landDetails>
  </land>
  <residential status="sold"><uniqueID>OLD-4</uniqueID><address><suburb>Manly</suburb><state>NSW</state><postcode>2095</postcode></address></residential>
  <residential status="current"><uniqueID>OLD-1</uniqueID><address><suburb>Manly</suburb><state>NSW</state><postcode>2095</postcode></address></residential>
  <residential status="current"><uniqueID>OLD-5</uniqueID><address><street>Nowhere St</street></address></residential>
</propertyList>
XML;
    }

    private function fakePhotos(): void
    {
        $jpeg = $this->jpeg();
        Http::fake([
            'photos.oldcrm.com.au/missing.jpg' => Http::response('', 404),
            'photos.oldcrm.com.au/*' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg']),
        ]);
    }

    /** Sold history (Sprint 34.1) is tested in MoveToSoldlyTest; these tests cover current listings only. */
    private function upload(string $xml): void
    {
        $this->actingAs($this->principal)->post('/agency/import', ['file' => UploadedFile::fake()->createWithContent('listings.xml', $xml), 'with_history' => '0'])->assertSessionHasNoErrors();
    }

    public function test_the_parser_reads_reaxml_and_refuses_anything_else(): void
    {
        $items = app(ReaxmlParser::class)->parse($this->xml());
        $this->assertCount(6, $items);
        [$house, $rental, $land] = $items;

        $this->assertSame(ListingType::Sale, $house['attributes']['listing_type']);
        $this->assertSame('house', $house['attributes']['property_type']);
        $this->assertSame(SaleMethod::Auction, $house['attributes']['sale_method']);
        $this->assertSame(1450000, $house['attributes']['price_min']);
        $this->assertSame(2, $house['attributes']['car_spaces']);
        $this->assertSame(['air_conditioning', 'swimming_pool', 'solar_panels'], $house['attributes']['features']);
        $this->assertSame('sam@harbour.com.au', $house['agents'][0]['email']);
        $this->assertCount(3, $house['photos']);
        $this->assertCount(1, $house['floor_plans']);

        $this->assertSame(600, $rental['attributes']['rent_per_week']); // $2,600 a month
        $this->assertFalse($rental['attributes']['display_street_address']);
        $this->assertSame('apartment', $rental['attributes']['property_type']);

        $this->assertSame(PropertyCategory::Land, $land['attributes']['category']);
        $this->assertSame('ha', $land['attributes']['land_area_unit']);
        $this->assertSame('hidden', $land['attributes']['price_mode']);

        foreach (['<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "b">]><propertyList/>', '<html></html>', 'not xml'] as $bad) {
            try {
                app(ReaxmlParser::class)->parse($bad);
                $this->fail('Accepted '.$bad);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_dry_run_shows_what_will_happen_and_changes_nothing(): void
    {
        $this->upload($this->xml());

        $this->assertSame(0, Listing::acrossAgencies()->count());
        $this->actingAs($this->principal)->get('/agency/import')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/import')
            ->where('preview.counts.new', 3)
            ->where('preview.counts.skip', 3)
            ->where('preview.rows.3.reason', 'Sold or leased (history not included)')
            ->where('preview.rows.4.reason', 'Appears twice in the file')
            ->where('preview.rows.5.reason', 'Address is incomplete')
            ->where('preview.agents.0.match', $this->agent->id)
            ->where('preview.agents.1.match', null));
    }

    public function test_listings_import_as_drafts_with_photos_and_agents_and_reimporting_updates_them(): void
    {
        $this->fakePhotos();
        $this->upload($this->xml());
        $import = ListingImport::query()->sole();

        $this->actingAs($this->principal)->post("/agency/import/{$import->id}/run", ['agents' => ['pat@oldagency.com.au' => $this->principal->id]])->assertSessionHas('status');

        $listings = Listing::acrossAgencies()->orderBy('id')->get();
        $this->assertCount(3, $listings);
        $this->assertTrue($listings->every(fn (Listing $l) => $l->status === ListingStatus::Draft && $l->source === 'import' && $l->agency_id === $this->agency->id));
        $this->assertSame(['OLD-1', 'OLD-2', 'OLD-3'], $listings->pluck('reaxml_unique_id')->all());
        $this->assertSame($this->agent->id, $listings[0]->lead_agent_id);
        $this->assertSame($this->principal->id, $listings[1]->lead_agent_id);
        $this->assertSame(2, $listings[0]->media()->where('type', MediaType::Photo->value)->count());
        $item = ListingImportItem::query()->where('unique_id', 'OLD-1')->sole();
        $this->assertSame([4, 2, 2], [$item->photos_expected, $item->photos_done, $item->photos_failed]); // a missing photo and a private address
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'intranet'));
        $this->assertSame(0, DB::table('listing_portal_states')->count()); // nothing goes to portals before approval
        $this->assertSame(['created' => 3, 'updated' => 0, 'history' => 0, 'skipped' => 3, 'photos' => 4], $import->fresh()?->summary);

        // The same file again: drafts are updated, not duplicated; listings approved since are left alone.
        $listings[2]->moveTo(ListingStatus::PendingApproval);
        $this->upload($this->xml('Sunny family home near the beach'));
        $second = ListingImport::query()->where('status', 'preview')->sole();
        $this->assertSame(['new' => 0, 'update' => 2, 'history' => 0, 'skip' => 4], $second->preview['counts']);
        $this->actingAs($this->principal)->post("/agency/import/{$second->id}/run");
        $this->assertSame(3, Listing::acrossAgencies()->count());
        $this->assertSame('Sunny family home near the beach', $listings[0]->fresh()?->headline);
        $this->assertSame(2, $listings[0]->media()->count()); // no photo copied twice
    }

    public function test_an_import_can_be_undone_for_seven_days_and_keeps_approved_listings(): void
    {
        $this->fakePhotos();
        $this->upload($this->xml());
        $import = ListingImport::query()->sole();
        $this->actingAs($this->principal)->post("/agency/import/{$import->id}/run");
        $approved = Listing::acrossAgencies()->where('reaxml_unique_id', 'OLD-2')->sole();
        $approved->moveTo(ListingStatus::PendingApproval);

        $this->actingAs($this->principal)->post("/agency/import/{$import->id}/undo")->assertSessionHas('status', 'Import undone: 2 draft listings removed or restored.');
        $this->assertSame(['OLD-2'], Listing::acrossAgencies()->pluck('reaxml_unique_id')->all());
        $this->assertSame('undone', $import->fresh()?->status);

        $this->upload($this->xml());
        $later = ListingImport::query()->where('status', 'preview')->sole();
        $this->actingAs($this->principal)->post("/agency/import/{$later->id}/run");
        $this->travel(8)->days();
        $this->actingAs($this->principal)->post("/agency/import/{$later->id}/undo")->assertSessionHasErrors('import');
    }

    public function test_feeds_can_be_fetched_from_public_addresses_only(): void
    {
        Http::fake(['feeds.oldcrm.com.au/*' => Http::response($this->xml())]);
        $this->actingAs($this->principal)->post('/agency/import', ['url' => 'https://feeds.oldcrm.com.au/harbour.xml'])->assertSessionHasNoErrors();
        $this->assertSame('https://feeds.oldcrm.com.au/harbour.xml', ListingImport::query()->sole()->source_name);

        $this->actingAs($this->principal)->post('/agency/import', ['url' => 'https://intranet.oldcrm.com.au/feed.xml'])->assertSessionHasErrors('url');
        $this->actingAs($this->principal)->post('/agency/import', ['url' => 'http://feeds.oldcrm.com.au/harbour.xml'])->assertSessionHasErrors('url');
        $this->actingAs($this->principal)->post('/agency/import', ['file' => UploadedFile::fake()->createWithContent('x.xml', '<html/>')])->assertSessionHasErrors('file');
    }

    public function test_only_principals_and_admins_import_and_only_their_own(): void
    {
        $this->actingAs($this->agent)->get('/agency/import')->assertForbidden();

        $this->upload($this->xml());
        $import = ListingImport::query()->sole();
        $other = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Principal)->create();
        $this->actingAs($other)->post("/agency/import/{$import->id}/run")->assertNotFound();
    }
}
