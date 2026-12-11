<?php

namespace Tests\Feature\Offer;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Inspection\InspectionReport;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Notifications\OfferReceived;
use App\Domain\Offer\OfferRoom;
use App\Domain\Offer\Offers;
use App\Domain\Offer\OfferTerms;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Verification\BuyerIdentity;
use App\Domain\Verification\Models\BuyerVerification;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class OfferDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    /** @var list<string> */
    private array $texts = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Australia/Sydney'));
        config(['inertia.ssr.enabled' => false, 'inbox.inbound_domain' => 'in.soldly.test', 'soldly.domains.house' => 'homes.soldly.test',
            'messaging.twilio.account_sid' => 'AC1', 'messaging.twilio.auth_token' => 'tok', 'messaging.twilio.sms_from' => '+61400000000']);
        Notification::fake();
        Http::fake(function (HttpRequest $r) {
            $this->texts[] = $r['To'].': '.$r['Body'];

            return Http::response(['sid' => 'SM'.uniqid(), 'status' => 'queued'], 201);
        });
        $this->seed([SellerPackageSeeder::class, AgencyPlanSeeder::class]);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Kate Seller', 'phone' => '0411 222 333']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'state' => 'VIC',
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Kew', 'postcode' => '3101', 'listed_at' => now()->subDays(10),
            'sale_method' => SaleMethod::PrivateTreaty, 'price_min' => 900000, 'price_max' => 990000, 'seller_package_id' => SellerPackage::query()->where('slug', 'plus')->value('id')]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $terms */
    private function offer(string $name, int $price, array $terms = [], ?Listing $listing = null): Offer
    {
        return app(Offers::class)->submit($listing ?? $this->listing, OfferTerms::from(['price' => $price, ...$terms]),
            ['name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).'@buyer.test', 'phone' => '04'.substr((string) crc32($name), 0, 8)], 'web', null, true);
    }

    public function test_offers_come_first_on_the_sellers_dashboard_with_each_opening_the_room(): void
    {
        $bea = $this->offer('Bea Buyer', 1000000, ['open_until' => now()->addHours(5)->setTimezone('Australia/Sydney')->format('Y-m-d H:i')]);
        $cal = $this->offer('Cal Buyer', 950000);
        $dan = $this->offer('Dan Buyer', 960000);
        app(OfferRoom::class)->counter($cal, OfferTerms::from(['price' => 1000000]), 'seller', $this->seller);
        app(OfferRoom::class)->decline($dan, 'seller', $this->seller, null);
        app(OfferRoom::class)->startRound($this->listing, now()->addDay(), false, null, $this->seller);
        $room = "/seller/offers/{$this->listing->public_id}";

        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('actions', function ($actions) use ($room) {
                $byKey = collect($actions)->keyBy('key');

                return $byKey['offers']['title'] === "Answer Bea Buyer's offer: \$1,000,000"
                    && $byKey['offers']['href'] === $room
                    && $byKey['offers-expiring']['title'] === '1 offer expires today'
                    && $byKey['offers-expiring']['detail'] === 'Bea Buyer at 3:00pm'
                    && str_starts_with($byKey->first(fn ($a) => str_starts_with($a['key'], 'round-'))['title'], 'Best and final closes Fri 11 Dec')
                    && $byKey['counters']['title'] === '1 counter-offer waiting on the buyer'
                    && $byKey->first(fn ($a) => str_starts_with($a['key'], 'price-'))['title'] === 'Update the price of 12 Harbour St, Kew VIC 3101 to at least $960,000';
            }));
        $this->assertNotNull($bea->fresh());
    }

    public function test_sealed_offers_stay_off_the_dashboard_and_the_vendor_report_shows_offers(): void
    {
        $this->offer('Bea Buyer', 1000000);
        $this->offer('Cal Buyer', 1050000);
        $report = app(InspectionReport::class)->for($this->listing);
        $this->assertSame(['count' => 2, 'open' => 2, 'highest' => '$1,050,000', 'status' => 'Offers are being considered.'], $report['offers']);
        $this->assertSame(2, array_sum(array_column($report['weeks'], 'offers')));
        $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/inspection-report")->assertInertia(fn (AssertableInertia $p) => $p->where('report.offers.highest', '$1,050,000'));

        $tender = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'sale_method' => SaleMethod::Tender,
            'seller_package_id' => SellerPackage::query()->where('slug', 'plus')->value('id')]);
        ListingOfferSettings::for($tender->id)->fill(['closes_at' => now()->addDays(3)])->save();
        $this->offer('Eve Buyer', 2000000, [], $tender);
        $this->assertSame(['count' => 1, 'open' => 1, 'highest' => null, 'status' => 'Offers are sealed until the closing date.'], app(InspectionReport::class)->for($tender)['offers']);
        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('actions', fn ($actions) => collect($actions)->firstWhere('key', 'offers')['title'] === 'Answer 2 offers'));
    }

    public function test_new_offers_are_texted_to_the_seller_outside_quiet_hours(): void
    {
        $this->offer('Bea Buyer', 1000000, ['conditions' => [['type' => 'finance', 'days' => 14]]]);
        Notification::assertSentTo($this->seller, OfferReceived::class);
        $text = collect($this->texts)->first(fn (string $t) => str_starts_with($t, '+61411222333'));
        $this->assertNotNull($text);
        $this->assertStringContainsString('New offer on 12 Harbour St, Kew VIC 3101: $1,000,000 · Subject to finance (14 days). Answer it in SoldSolo: http', $text);

        $this->texts = [];
        Carbon::setTestNow(Carbon::parse('2026-12-10 22:30', 'Australia/Sydney'));
        $this->offer('Cal Buyer', 1100000);
        $this->assertNull(collect($this->texts)->first(fn (string $t) => str_starts_with($t, '+61411222333')));
        Notification::assertSentToTimes($this->seller, OfferReceived::class, 2);
    }

    public function test_every_change_to_an_offer_is_an_outbox_event(): void
    {
        $bea = $this->offer('Bea Buyer', 1000000);
        app(Offers::class)->update($bea, OfferTerms::from(['price' => 1020000]));
        app(OfferRoom::class)->counter($bea, OfferTerms::from(['price' => 1050000]), 'seller', $this->seller);
        app(OfferRoom::class)->buyerAccept($bea->refresh());
        $cal = $this->offer('Cal Buyer', 900000);
        app(OfferRoom::class)->decline($cal, 'seller', $this->seller, null);
        $dan = $this->offer('Dan Buyer', 800000);
        app(Offers::class)->withdraw($dan);

        $this->assertSame(
            ['offer.submitted', 'offer.updated', 'offer.countered', 'offer.accepted', 'offer.submitted', 'offer.declined', 'offer.submitted', 'offer.withdrawn'],
            OutboxEvent::query()->where('aggregate_type', 'offer')->orderBy('id')->pluck('event_type')->all(),
        );
    }

    public function test_buyers_are_told_of_the_vendors_pre_auction_instruction_and_the_accepted_offer_keeps_the_id_record(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', 'pro')->value('id'),
            'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'status' => ListingStatus::Active, 'state' => 'VIC', 'sale_method' => SaleMethod::Auction]);
        ListingOfferSettings::for($listing->id)->fill(['pre_auction' => true, 'vendor_instructions' => ['not_pre_auction' => true, 'how' => 'Email, 3 Dec']])->save();
        // The notice, on a listing shown on SoldSolo's own storefront.
        $this->listing->forceFill(['sale_method' => SaleMethod::Auction])->saveQuietly();
        ListingOfferSettings::for($this->listing->id)->fill(['pre_auction' => true, 'vendor_instructions' => ['not_pre_auction' => true]])->save();
        $page = 'http://homes.soldly.test'.app(PublicListings::class)->path($this->listing);
        $this->get($page.'/offer')->assertInertia(fn (AssertableInertia $p) => $p->where('notices.vendor_instruction', fn (string $t) => str_contains($t, 'not to be told about offers before the auction')));

        $offer = $this->offer('Bea Buyer', 1500000, [], $listing);
        BuyerVerification::query()->create([...BuyerIdentity::keys($offer->contact), 'method' => 'connectid', 'status' => 'verified',
            'given_name' => 'Bea', 'family_name' => 'Buyer', 'provider' => 'Example Bank', 'verified_at' => now(), 'expires_at' => now()->addYear()]);
        app(OfferRoom::class)->accept($offer, 'agent', $principal);
        $this->actingAs($principal)->get("/agency/offers/{$listing->public_id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('offers.0.identity.record', fn (string $t) => str_starts_with($t, 'ID verified through Example Bank on 10 Dec 2026 (Bea Buyer). A supporting record for your AML/CTF customer due diligence')));
        $pdf = $this->actingAs($principal)->get("/agency/offers/{$listing->public_id}/register.pdf")->assertOk()->getContent();
        preg_match_all('/stream\n(.*?)\nendstream/s', (string) $pdf, $m);
        $text = implode('', array_map(fn ($x) => (string) @gzuncompress($x), $m[1]));
        $this->assertStringContainsString('ID verified through Example Bank on 10 Dec 2026', $text);
    }
}
