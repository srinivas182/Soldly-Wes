<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\Inspections;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 47.4: buyer leads across listings, the per-listing reports and the seller's name switch. */
class BuyerLeadsDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $wes;

    private User $amani;

    private Listing $manly;

    private Listing $dee;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'inbox.inbound_domain' => 'in.soldly.test']);
        $this->withoutMiddleware(ThrottleRequests::class);
        Notification::fake();
        Http::fake();
        $this->agency = Agency::factory()->create(['name' => 'NorthBank']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'NorthBank', 'slug' => 'northbank']);
        $this->wes = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Wes Agent']);
        $this->amani = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Amani Agent']);
        $this->manly = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->wes->id, 'status' => ListingStatus::Active, 'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095']);
        $this->dee = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->amani->id, 'status' => ListingStatus::Active, 'suburb_name' => 'Dee Why', 'state' => 'NSW']);
        $inspections = app(Inspections::class);
        $open = Inspection::query()->create(['listing_id' => $this->manly->id, 'type' => InspectionType::OpenHome, 'starts_at' => now()->subMinutes(10), 'ends_at' => now()->addMinutes(20), 'host_user_id' => $this->wes->id]);
        $ana = $inspections->checkIn($open, ['name' => 'Ana Buyer', 'email' => 'ana@buyer.test', 'phone' => '0412 111 222'], 'host', $this->wes->id);
        $inspections->feedback($ana, ['opinion' => 'love', 'price' => 'about_right', 'wants_contract' => true]);
        $inspections->checkIn($open, ['name' => 'Ben Buyer', 'email' => 'ben@buyer.test'], 'qr');
        // Ana also enquired on the website: still one row for her on Manly.
        Enquiry::query()->create(['listing_id' => $this->manly->id, 'agency_id' => $this->agency->id, 'assigned_to' => $this->wes->id, 'source' => 'storefront', 'status' => 'new', 'name' => 'Ana Buyer', 'email' => 'ANA@buyer.test', 'received_at' => now()->subDay()]);
        Enquiry::query()->create(['listing_id' => $this->dee->id, 'agency_id' => $this->agency->id, 'assigned_to' => $this->amani->id, 'source' => 'storefront', 'status' => 'new', 'name' => 'Cat Buyer', 'email' => 'cat@buyer.test', 'received_at' => now()->addMinutes(5)]);
    }

    public function test_the_agency_searches_filters_and_sorts_every_buyer(): void
    {
        $principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->actingAs($principal)->get('/agency/buyer-leads')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('leads/buyer-leads')
            ->where('results.total', 3)->where('results.rows.0.name', 'Ana Buyer')->where('results.rows.0.band', 'warm')->where('results.rows.0.score', 55)->where('results.rows.0.next', 'Send the contract')
            ->where('results.rows.0.enquiries', 2)->where('results.rows.0.agent', 'Wes Agent')->has('agents', 3));

        $rows = fn (string $query) => $this->get('/agency/buyer-leads?'.$query)->viewData('page')['props']['results']['rows'];
        $this->assertSame(['Cat Buyer'], array_column($rows('agent='.$this->amani->id), 'name'));
        $this->assertSame(['Ana Buyer'], array_column($rows('q=0412%20111'), 'name'));
        $this->assertSame(['Ben Buyer'], array_column($rows('q=ben'), 'name'));
        $this->assertSame(['Ana Buyer', 'Ben Buyer'], array_column($rows('source=open_inspection'), 'name'));
        $this->assertSame(['Ana Buyer'], array_column($rows('band=warm'), 'name'));
        $this->assertSame([], array_column($rows('band=hot'), 'name'));
        $this->assertSame(['Ben Buyer', 'Cat Buyer'], array_column($rows('max=20&sort=score'), 'name'));
        $this->assertSame(['Cat Buyer', 'Ben Buyer'], array_column($rows('max=20&sort=recent'), 'name'));
        $this->assertSame(['Ana Buyer', 'Cat Buyer'], array_column($rows('followed=no'), 'name')); // Ana's website enquiry is still unanswered
        $this->assertSame(['Ana Buyer', 'Ben Buyer'], array_column($rows('listing='.$this->manly->public_id), 'name'));
        $this->get('/agency/buyer-leads?listing='.$this->manly->public_id)->assertInertia(fn (AssertableInertia $p) => $p->where('chosen.seller_names', false));

        // An agent sees only their own listings' buyers.
        $this->actingAs($this->amani)->get('/agent/buyer-leads')->assertInertia(fn (AssertableInertia $p) => $p->where('results.total', 1)->where('agents', []));
    }

    public function test_reports_keep_contact_details_from_the_vendor_and_names_follow_the_switch(): void
    {
        $this->actingAs($this->wes);
        $csv = $this->get("/agent/buyer-leads/listings/{$this->manly->public_id}/buyers.csv")->assertOk()->getContent();
        $this->assertStringContainsString('ana@buyer.test', (string) $csv);
        $this->assertStringStartsWith('Name,Email,Mobile', (string) $csv);
        $this->assertDatabaseHas('audit_logs', ['event' => 'buyer_leads.csv']);
        $this->get("/agent/buyer-leads/listings/{$this->dee->public_id}/buyers.csv")->assertNotFound(); // not Wes's listing

        $pdf = (string) $this->get("/agent/buyer-leads/listings/{$this->manly->public_id}/report.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringNotContainsString('ana@buyer.test', $pdf);
        $this->assertStringNotContainsString('0412', $pdf);
        $this->assertStringNotContainsString('Ana Buyer', $pdf); // names are off by default

        $settings = ListingOfferSettings::for($this->manly->id);
        $settings->vendor_token = Str::random(40);
        $settings->save();
        $this->get('/vendor/'.$settings->vendor_token)->assertInertia(fn (AssertableInertia $p) => $p->where('buyers', null));

        $this->put("/agent/buyer-leads/listings/{$this->manly->public_id}/seller-names", ['show' => true])->assertSessionHasNoErrors();
        $pdf = (string) $this->get("/agent/buyer-leads/listings/{$this->manly->public_id}/report.pdf")->getContent();
        $this->assertStringContainsString('Ana Buyer', $pdf);
        $this->assertStringNotContainsString('ana@buyer.test', $pdf);
        auth()->logout();
        $this->get('/vendor/'.$settings->vendor_token)->assertInertia(fn (AssertableInertia $p) => $p->where('buyers.0.name', 'Ana Buyer')
            ->where('buyers', fn ($b) => ! str_contains((string) json_encode($b), '@')));
        $this->assertStringStartsWith('%PDF', (string) $this->get('/vendor/'.$settings->vendor_token.'/report.pdf')->assertOk()->getContent());
    }

    public function test_private_sellers_see_their_own_buyers_except_those_who_kept_details_private(): void
    {
        $seller = User::factory()->create();
        $home = Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id, 'status' => ListingStatus::Active]);
        $open = Inspection::query()->create(['listing_id' => $home->id, 'type' => InspectionType::OpenHome, 'starts_at' => now()->subMinutes(10), 'ends_at' => now()->addMinutes(20), 'host_user_id' => $seller->id]);
        app(Inspections::class)->checkIn($open, ['name' => 'Dan Buyer', 'email' => 'dan@buyer.test', 'share_with_seller' => true], 'qr');
        app(Inspections::class)->checkIn($open, ['name' => 'Eve Buyer', 'email' => 'eve@buyer.test', 'share_with_seller' => false], 'qr');

        $rows = $this->actingAs($seller)->get('/seller/buyer-leads')->assertOk()->viewData('page')['props']['results']['rows'];
        $names = array_column($rows, 'name');
        sort($names);
        $this->assertSame(['A buyer who kept their details private', 'Dan Buyer'], $names);
        $this->assertNull(collect($rows)->firstWhere('name', 'A buyer who kept their details private')['email']);
        $this->assertSame(0, DB::table('enquiries')->where('listing_id', $this->manly->id)->where('email', 'eve@buyer.test')->count());
        $this->get("/seller/buyer-leads/listings/{$home->public_id}/buyers.csv")->assertNotFound(); // the CSV is for agency staff
        $this->assertStringStartsWith('%PDF', (string) $this->get("/seller/buyer-leads/listings/{$home->public_id}/report.pdf")->assertOk()->getContent());
    }
}
