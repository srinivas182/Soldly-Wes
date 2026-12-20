<?php

namespace Tests\Feature\Marketplace;

use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Esign\Models\Envelope;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketplace\FullServiceMoves;
use App\Domain\Marketplace\Models\FullServiceMove;
use App\Domain\Marketplace\Models\SellerReport;
use App\Domain\Marketplace\Notifications\SellerWeeklyReport;
use App\Domain\Marketplace\SellerReports;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class FullServiceTest extends TestCase
{
    use MarketplaceFixtures, RefreshDatabase;

    private Suburb $seaview;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-03-01 10:00', 'Australia/Melbourne'));
        config(['inertia.ssr.enabled' => false, 'services.stripe.secret' => 'sk_test_123', 'soldly.domains.house' => 'homes.soldly.test']);
        $this->seed([AgencyPlanSeeder::class, SellerPackageSeeder::class]);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC', 'latitude' => '-37.8000000', 'longitude' => '145.0000000']);
        $this->seller = User::factory()->create(['name' => 'Sally Seller', 'phone' => '+61412345678']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'state' => 'VIC', 'suburb_id' => $this->seaview->id, 'suburb_name' => 'Seaview',
            'postcode' => '3999', 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(10), 'package_paid_at' => now()->subDays(10),
            'seller_package_id' => SellerPackage::query()->where('slug', 'plus')->value('id')]);
        Notification::fake();
        Http::fake(['api.stripe.com/v1/refunds' => Http::response(['id' => 're_1', 'status' => 'succeeded'])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function paidOrder(int $packageCents = 60000): Order
    {
        $order = Order::query()->create(['kind' => OrderKind::SellerPackage, 'user_id' => $this->seller->id, 'listing_id' => $this->listing->id, 'buyer_name' => 'Sally', 'buyer_email' => $this->seller->email,
            'subtotal_cents' => $packageCents + 9900, 'total_cents' => $packageCents + 9900, 'gst_cents' => 0, 'status' => OrderStatus::Paid, 'paid_at' => now()->subDays(10), 'stripe_payment_intent_id' => 'pi_pkg']);
        $order->items()->create(['description' => 'Plus', 'unit_price_cents' => $packageCents, 'total_cents' => $packageCents, 'is_addon' => false]);
        $order->items()->create(['description' => 'Signboard', 'unit_price_cents' => 9900, 'total_cents' => 9900, 'is_addon' => true]);

        return $order;
    }

    /** QA round 4 (X-05): on the demo site a listing in a suburb with no map position still gets the demo agencies. */
    public function test_on_the_demo_site_a_listing_without_a_map_position_is_still_offered_full_service(): void
    {
        $this->helpAgency($this->seaview);
        $nowhere = Suburb::factory()->create(['name' => 'Nowhere', 'postcode' => '3998', 'state' => 'VIC', 'latitude' => null, 'longitude' => null]);
        $this->listing->forceFill(['suburb_id' => $nowhere->id])->save();

        $this->assertSame([], app(FullServiceMoves::class)->options($this->listing->fresh()), 'Off the demo, distance still decides.');

        config(['soldly.demo.enabled' => true]);
        $options = app(FullServiceMoves::class)->options($this->listing->fresh());
        $this->assertSame('Harbour Realty', $options[0]['name'] ?? null);
    }

    public function test_a_seller_moves_to_full_service_with_the_referral_fee_shown_and_the_unused_package_refunded(): void
    {
        [$harbour, $principal] = $this->helpAgency($this->seaview);
        $this->paidOrder();
        $enquiry = app(ListingEnquiries::class)->receive($this->listing, ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'phone' => '0412 999 888', 'message' => 'Hi'], EnquirySource::SoldSolo);

        $this->actingAs($this->seller)->get('/get-help/full-service')->assertInertia(fn (AssertableInertia $p) => $p->component('help/full-service')
            ->where('listings.0.options.0.name', 'Harbour Realty')->where('listings.0.refund.amount', '$400')->where('referral_percent', 20));
        $this->post('/get-help/full-service', ['listing' => $this->listing->public_id, 'agency_id' => $harbour->id, 'note' => 'Too busy to sell it myself'])->assertSessionHasErrors('agree');
        $this->post('/get-help/full-service', ['listing' => $this->listing->public_id, 'agency_id' => $harbour->id, 'note' => 'Too busy to sell it myself', 'agree' => true])->assertSessionHas('status');
        $move = FullServiceMove::query()->firstOrFail();

        $this->actingAs($principal)->get('/agency/help/full-service')->assertInertia(fn (AssertableInertia $p) => $p->where('requests.0.status', 'requested'));
        $this->post('/agency/help/full-service/'.$move->id.'/accept', ['commission_percent' => 2.2, 'marketing' => 1500, 'note' => 'Photos and a board included'])->assertSessionHas('status');
        $move->refresh();
        $this->assertSame('agreement_sent', $move->status);
        $envelope = Envelope::query()->findOrFail($move->envelope_id);
        $this->assertSame('full_service', $envelope->kind);

        $this->actingAs($this->seller)->get('/get-help/full-service')->assertInertia(fn (AssertableInertia $p) => $p->where('moves.0.commission', '2.20')->where('moves.0.referral', 20)->has('moves.0.sign_url'));

        $envelope->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
        app(Outbox::class)->record('envelope', $envelope->id, 'envelope.completed', ['kind' => 'full_service']);
        $this->artisan('soldly:outbox:dispatch');

        $move->refresh();
        $this->assertSame('moved', $move->status);
        $listing = Listing::acrossAgencies()->findOrFail($this->listing->id);
        $this->assertSame($harbour->id, $listing->agency_id);
        $this->assertNull($listing->seller_id);
        $this->assertSame($principal->id, $listing->lead_agent_id);
        $this->assertSame($harbour->id, Enquiry::acrossAgencies()->findOrFail($enquiry->id)->agency_id);
        // 20 of 30 days unused: $600 x 2/3 = $400; the signboard add-on is not refunded.
        $this->assertSame(40000, $move->refund_cents);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'refunds') && $r['amount'] === 40000);

        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p->where('moved.0.agency', 'Harbour Realty'));
        $this->actingAs($principal)->get('/agency/help/reports')->assertInertia(fn (AssertableInertia $p) => $p->where('full_service', 1));

        // When it sells, 20% of the agency's commission is due to SoldSolo.
        $listing->forceFill(['status' => ListingStatus::Sold, 'sold_price' => 1000000, 'sold_at' => now()])->save();
        $this->artisan('soldly:outbox:dispatch');
        $this->assertSame(440000, $move->refresh()->referral_due_cents);
    }

    public function test_an_agency_declines_and_after_30_days_nothing_is_refunded(): void
    {
        [$harbour, $principal] = $this->helpAgency($this->seaview);
        $this->paidOrder();
        $this->travel(31)->days();
        $this->actingAs($this->seller)->get('/get-help/full-service')->assertInertia(fn (AssertableInertia $p) => $p->where('listings.0.refund', null));
        $this->post('/get-help/full-service', ['listing' => $this->listing->public_id, 'agency_id' => $harbour->id, 'agree' => true]);
        // Only one open request at a time.
        $this->post('/get-help/full-service', ['listing' => $this->listing->public_id, 'agency_id' => $harbour->id, 'agree' => true])->assertSessionHasErrors('agency_id');
        $move = FullServiceMove::query()->firstOrFail();
        $this->actingAs($principal)->post('/agency/help/full-service/'.$move->id.'/decline', ['reason' => 'Outside our area'])->assertSessionHas('status');
        $this->assertSame('declined', $move->refresh()->status);
        $this->assertNull(Listing::acrossAgencies()->findOrFail($this->listing->id)->agency_id);
        $this->assertSame(0, app(FullServiceMoves::class)->refundFor($this->listing->refresh())['cents']);
    }

    public function test_the_weekly_report_has_soldly_and_portal_figures_and_one_suggestion(): void
    {
        $portal = DB::table('portals')->insertGetId(['key' => 'rea', 'name' => 'realestate.com.au', 'method' => 'reaxml', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('listing_views')->insert(['listing_id' => $this->listing->id, 'date' => '2027-02-23', 'views' => 140]);
        DB::table('listing_portal_stats')->insert(['listing_id' => $this->listing->id, 'portal_id' => $portal, 'date' => '2027-02-24', 'views' => 900]);
        app(ListingEnquiries::class)->receive($this->listing, ['name' => 'Bea', 'email' => 'bea@buyer.test', 'phone' => '0412 999 888'], EnquirySource::RealEstateComAu);
        Enquiry::acrossAgencies()->update(['received_at' => Carbon::parse('2027-02-25')]);

        $sent = app(SellerReports::class)->sendWeekly(Carbon::parse('2027-03-01 08:00', 'Australia/Sydney'));
        $this->assertSame(1, $sent);
        Notification::assertSentTo($this->seller, SellerWeeklyReport::class);
        $report = SellerReport::query()->firstOrFail();
        $this->assertSame('2027-02-22', $report->week_starting->toDateString());
        $this->assertSame(140, $report->figures['soldly_views']);
        $this->assertSame([['portal' => 'realestate.com.au', 'views' => 900]], $report->figures['portals']);
        $this->assertSame(1, $report->figures['portal_enquiries']);
        $this->assertStringContainsString('open homes', $report->suggestion);
        $this->assertSame(0, app(SellerReports::class)->sendWeekly(Carbon::parse('2027-03-01 08:00', 'Australia/Sydney')));

        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p->where('listings.0.report.soldly_views', 140)->where('listings.0.report.portals.0.views', 900));
    }

    public function test_the_storefront_home_shows_real_agencies_and_prices(): void
    {
        $this->helpAgency($this->seaview, ['host_open_home' => 220]);
        $this->get('http://homes.soldly.test/')->assertInertia(fn (AssertableInertia $p) => $p->component('storefront/home')
            ->where('helpers.0.name', 'Harbour Realty')->where('helpers.0.prices.0.price', '$220'));
    }
}
