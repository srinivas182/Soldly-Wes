<?php

namespace Tests\Feature\Buyer;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Buyer\Briefs;
use App\Domain\Buyer\Matching\DemandCounter;
use App\Domain\Buyer\Models\BriefReply;
use App\Domain\Buyer\Models\BuyerBrief;
use App\Domain\Buyer\Models\BuyerProfile;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Buyer\Notifications\BriefReplyAccepted;
use App\Domain\Buyer\Notifications\BriefReplyReceived;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Valuation\PropertyType;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BriefsTest extends TestCase
{
    use RefreshDatabase;

    private Suburb $seaview;

    private Suburb $faraway;

    private User $buyer;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Australia/Sydney'));
        Notification::fake();
        config(['inertia.ssr.enabled' => false]);
        $this->seed([StorefrontSeeder::class, SellerPackageSeeder::class, AgencyPlanSeeder::class]);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC', 'latitude' => '-37.8000000', 'longitude' => '145.0000000']);
        $this->faraway = Suburb::factory()->create(['name' => 'Faraway', 'postcode' => '3500', 'state' => 'VIC', 'latitude' => '-36.0000000', 'longitude' => '143.0000000']);
        $this->buyer = User::factory()->create(['name' => 'Bea Buyer', 'email' => 'bea@buyer.test']);
        BuyerProfile::query()->create(['user_id' => $this->buyer->id, 'mobile' => '+61412345678', 'mobile_verified_at' => now()]);
        $this->seller = User::factory()->create(['name' => 'Kate Seller', 'email' => 'kate@seller.test']);
        $this->listing = $this->home($this->seller);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $attributes */
    private function home(?User $seller, array $attributes = []): Listing
    {
        return Listing::factory()->create([
            'agency_id' => null, 'seller_id' => $seller?->id, 'status' => ListingStatus::Active, 'listed_at' => now(),
            'suburb_id' => $this->seaview->id, 'suburb_name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC',
            'latitude' => '-37.8000000', 'longitude' => '145.0000000', 'property_type' => 'house', 'price_min' => 1_000_000, 'price_max' => 1_000_000,
            'bedrooms' => 4, 'features' => [], 'seller_package_id' => SellerPackage::query()->where('slug', 'plus')->value('id'),
            ...$attributes,
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(array $extra = []): array
    {
        return ['suburb_ids' => [$this->seaview->id], 'property_types' => ['house'], 'min_bedrooms' => 4, 'max_price' => 2_400_000,
            'finance' => 'arranging', 'timing' => 'now', 'note' => 'Quiet street near the beach', 'posted_as' => 'buyer', ...$extra];
    }

    private function brief(?User $user = null): BuyerBrief
    {
        $this->actingAs($user ?? $this->buyer)->post('/buyer/briefs', $this->payload())->assertSessionHas('status');

        return BuyerBrief::query()->latest('id')->firstOrFail();
    }

    public function test_buyers_with_a_confirmed_mobile_post_anonymous_briefs_for_90_days(): void
    {
        $noMobile = User::factory()->create();
        $this->actingAs($noMobile)->post('/buyer/briefs', $this->payload())->assertSessionHasErrors('posted_as');
        $this->actingAs($this->buyer)->post('/buyer/briefs', $this->payload(['note' => 'Call me on 0412 345 678']))->assertSessionHasErrors('note');
        $this->post('/buyer/briefs', $this->payload(['finance' => 'preapproved']))->assertSessionHasErrors('finance');

        $brief = $this->brief();
        $this->assertSame('A buyer looking for a 4-bed house in Seaview, up to $2.4m, arranging finance, ready now.', $brief->summary());
        $this->assertTrue($brief->expires_at->equalTo(now()->addDays(90)));

        $this->get('/buyer/briefs')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/buyer/briefs')->has('briefs', 1)->where('can_post', true));
        $this->post("/buyer/briefs/{$brief->id}/pause");
        $this->assertSame('paused', $brief->fresh()?->status);
        $this->post("/buyer/briefs/{$brief->id}/renew");
        $this->assertSame('live', $brief->fresh()?->status);
    }

    public function test_a_buyers_agent_brief_waits_for_a_licence_check(): void
    {
        $agent = User::factory()->create();
        $this->actingAs($agent)->post('/buyer/briefs', $this->payload(['posted_as' => 'agent']))->assertSessionHasErrors(['agent_licence', 'agent_licence_state']);
        $this->post('/buyer/briefs', $this->payload(['posted_as' => 'agent', 'agent_licence' => '123456', 'agent_licence_state' => 'VIC']))->assertSessionHas('status');
        $brief = BuyerBrief::query()->sole();
        $this->assertFalse(BuyerBrief::query()->visible()->exists());

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/trust')->assertInertia(fn (AssertableInertia $page) => $page->component('admin/trust')->has('licences', 1));
        $this->post("/admin/trust/briefs/{$brief->id}/licence")->assertSessionHas('status');
        $this->assertTrue(BuyerBrief::query()->visible()->exists());
        $this->assertStringStartsWith("A buyer's agent for a client looking for", $brief->fresh()?->summary() ?? '');
    }

    public function test_sellers_nearby_see_briefs_without_names_and_answer_through_soldly(): void
    {
        $brief = $this->brief();
        $farSeller = User::factory()->create();
        $this->home($farSeller, ['suburb_id' => $this->faraway->id, 'suburb_name' => 'Faraway', 'postcode' => '3500', 'latitude' => '-36.0000000', 'longitude' => '143.0000000']);

        $page = $this->actingAs($this->seller)->get('/seller/briefs');
        $page->assertInertia(fn (AssertableInertia $p) => $p->component('briefs/answer')->has('briefs', 1)->where('briefs.0.summary', $brief->summary())->where('replies_left', 20));
        $this->assertStringNotContainsString('bea@buyer.test', (string) $page->getContent());
        $this->assertStringNotContainsString('Bea Buyer', (string) $page->getContent());
        $this->actingAs($farSeller)->get('/seller/briefs')->assertInertia(fn (AssertableInertia $p) => $p->has('briefs', 0));
        $this->post("/seller/briefs/{$brief->id}/reply", ['kind' => 'offmarket', 'text' => 'A house'])->assertSessionHasErrors('brief');

        $this->actingAs($this->seller)->post("/seller/briefs/{$brief->id}/reply", ['kind' => 'listing', 'listing' => $this->listing->public_id, 'text' => 'Email me at kate@seller.test'])->assertSessionHasErrors('text');
        $this->post("/seller/briefs/{$brief->id}/reply", ['kind' => 'listing', 'listing' => $this->listing->public_id, 'text' => 'Four bedrooms, five minutes to the beach.'])->assertSessionHas('status');
        Notification::assertSentTo($this->buyer, BriefReplyReceived::class);
        $this->post("/seller/briefs/{$brief->id}/reply", ['kind' => 'offmarket', 'text' => 'Another home'])->assertSessionHasErrors('brief');

        // The buyer sees it, and decides to share their details: an enquiry in the seller's inbox.
        $this->actingAs($this->buyer)->get('/buyer/briefs')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('briefs.0.replies.0.kind', 'listing')->where('briefs.0.replies.0.from', 'A seller')->where('briefs.0.replies.0.status', 'seen'));
        $reply = BriefReply::query()->sole();
        $this->assertSame('seen', $reply->status);
        $this->post("/buyer/brief-replies/{$reply->id}/accept", ['phone' => '0412 345 678'])->assertSessionHas('status');
        $enquiry = Enquiry::acrossAgencies()->sole();
        $this->assertSame('bea@buyer.test', $enquiry->email);
        $this->assertSame($this->listing->id, $enquiry->listing_id);
        $this->assertSame('accepted', $reply->fresh()?->status);

        $this->actingAs($this->seller)->get('/seller/briefs')->assertInertia(fn (AssertableInertia $p) => $p->where('briefs.0.my_reply.status', 'accepted'));
    }

    public function test_off_market_answers_and_previews(): void
    {
        $brief = $this->brief();
        $this->actingAs($this->seller)->post("/seller/briefs/{$brief->id}/reply", ['kind' => 'offmarket'])->assertSessionHasErrors('text');
        $draft = $this->home($this->seller, ['status' => ListingStatus::Draft]);
        $this->post("/seller/briefs/{$brief->id}/reply", ['kind' => 'preview', 'listing' => $this->listing->public_id])->assertSessionHasErrors('listing');
        $this->post("/seller/briefs/{$brief->id}/reply", ['kind' => 'preview', 'listing' => $draft->public_id])->assertSessionHas('status');
        $this->actingAs($this->buyer)->get('/buyer/briefs')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('briefs.0.replies.0.kind', 'preview')->where('briefs.0.replies.0.home.address', 'Seaview VIC')->where('briefs.0.replies.0.home.url', null));

        $other = User::factory()->create(['email' => 'owner@else.test']);
        $this->home($other);
        $this->actingAs($other)->post("/seller/briefs/{$brief->id}/reply", ['kind' => 'offmarket', 'text' => 'Four bedrooms with a pool, not advertised.'])->assertSessionHas('status');
        $reply = BriefReply::query()->where('kind', 'offmarket')->sole();
        $this->actingAs($this->buyer)->post("/buyer/brief-replies/{$reply->id}/accept")->assertSessionHas('status');
        Notification::assertSentTo($other, BriefReplyAccepted::class, fn (BriefReplyAccepted $n) => $n->reply->is($reply));
    }

    public function test_declines_and_reports_slow_a_sender_down(): void
    {
        $briefs = [];
        foreach (range(1, 4) as $i) {
            $user = User::factory()->create();
            BuyerProfile::query()->create(['user_id' => $user->id, 'mobile' => '+6141234567'.$i, 'mobile_verified_at' => now()]);
            $briefs[] = $this->brief($user);
        }
        $briefs = array_map(fn (BuyerBrief $b) => $b->fresh(), $briefs);
        foreach (array_slice($briefs, 0, 3) as $brief) {
            $this->actingAs($this->seller)->post("/seller/briefs/{$brief->id}/reply", ['kind' => 'offmarket', 'text' => 'A two bedroom unit'])->assertSessionHas('status');
        }
        $replies = BriefReply::query()->orderBy('id')->get();
        $this->actingAs($briefs[0]->user)->post("/buyer/brief-replies/{$replies[0]->id}/decline");
        $this->actingAs($briefs[1]->user)->post("/buyer/brief-replies/{$replies[1]->id}/decline");
        $this->actingAs($briefs[2]->user)->post("/buyer/brief-replies/{$replies[2]->id}/report", ['reason' => 'Not what I asked for'])->assertSessionHas('status');
        $this->assertSame('reported', $replies[2]->fresh()?->status);

        $this->assertSame(0, app(Briefs::class)->repliesLeft($this->seller), 'slowed to three a week, all used');
        $this->actingAs($this->seller)->post("/seller/briefs/{$briefs[3]->id}/reply", ['kind' => 'offmarket', 'text' => 'Another'])->assertSessionHasErrors('brief');

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/trust')->assertInertia(fn (AssertableInertia $page) => $page->has('replies', 1));
        $this->post("/admin/trust/replies/{$replies[2]->id}", ['action' => 'remove']);
        $this->assertSame('removed', $replies[2]->fresh()?->status);
    }

    public function test_three_reports_hide_a_brief_until_the_team_looks(): void
    {
        $brief = $this->brief();
        foreach (range(1, 3) as $i) {
            $seller = User::factory()->create();
            $this->home($seller);
            $this->actingAs($seller)->post("/seller/briefs/{$brief->id}/report", ['reason' => 'Looks like spam'])->assertSessionHas('status');
        }
        $this->assertSame('removed', $brief->fresh()?->status);
        $this->actingAs($this->seller)->get('/seller/briefs')->assertInertia(fn (AssertableInertia $p) => $p->has('briefs', 0));

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->post("/admin/trust/briefs/{$brief->id}", ['action' => 'restore']);
        $this->assertSame('live', $brief->fresh()?->status);
    }

    public function test_starter_agencies_see_briefs_but_pro_agencies_answer(): void
    {
        $brief = $this->brief();
        foreach (['starter' => false, 'pro' => true] as $plan => $canReply) {
            $agency = Agency::factory()->create();
            $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
            AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', $plan)->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
            $home = $this->home(null, ['agency_id' => $agency->id]);

            $this->actingAs($principal)->get('/agency/briefs')->assertInertia(fn (AssertableInertia $p) => $p->has('briefs', 1)->where('can_reply', $canReply));
            $response = $this->post("/agency/briefs/{$brief->id}/reply", ['kind' => 'listing', 'listing' => $home->public_id]);
            $canReply ? $response->assertSessionHas('status') : $response->assertSessionHasErrors('brief');
        }
        $this->assertSame(1, BriefReply::query()->count());
    }

    public function test_briefs_count_in_demand_once_per_buyer(): void
    {
        foreach (range(1, 2) as $i) {
            $search = BuyerSearch::query()->create(['user_id' => User::factory()->create()->id, 'property_types' => [], 'token' => Str::random(48), 'confirmed_at' => now()]);
            $search->suburbs()->sync([$this->seaview->id]);
        }
        $counter = app(DemandCounter::class);
        $this->assertNull($counter->forDisplay($this->seaview, PropertyType::House, 4, 1_000_000)['count']);

        $this->brief();
        // The same buyer also has a saved search: still one buyer.
        BuyerSearch::query()->create(['user_id' => $this->buyer->id, 'property_types' => [], 'token' => Str::random(48), 'confirmed_at' => now()])->suburbs()->sync([$this->seaview->id]);

        $this->assertSame(3, $counter->forDisplay($this->seaview, PropertyType::House, 4, 1_000_000)['count']);
        $this->assertSame(3, $counter->suburbBuyers($this->seaview));
    }

    public function test_briefs_expire_after_90_days_and_are_deleted_six_months_later(): void
    {
        $brief = $this->brief();
        Carbon::setTestNow(now()->addDays(91));
        $this->artisan('soldly:briefs:expire')->assertSuccessful();
        $this->assertSame('expired', $brief->fresh()?->status);

        Carbon::setTestNow(now()->addMonths(6)->addDay());
        $this->artisan('soldly:briefs:expire')->assertSuccessful();
        $this->assertNull($brief->fresh());
    }
}
