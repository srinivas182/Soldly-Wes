<?php

namespace Tests\Feature\Buyer;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Buyer\Invitations;
use App\Domain\Buyer\Matching\DemandCounter;
use App\Domain\Buyer\Matching\MatchScores;
use App\Domain\Buyer\Models\BuyerInvitation;
use App\Domain\Buyer\Models\BuyerProfile;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Buyer\Models\MatchScore;
use App\Domain\Buyer\Notifications\HomeForYou;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Shared\Audit\AuditLog;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\ListingLoopPreviews;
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

class MatchingTest extends TestCase
{
    use RefreshDatabase;

    private Suburb $seaview;

    private Suburb $hillcrest;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Australia/Sydney'));
        Notification::fake();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test']);
        $this->seed([StorefrontSeeder::class, SellerPackageSeeder::class, AgencyPlanSeeder::class]);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC', 'latitude' => '-37.8000000', 'longitude' => '145.0000000']);
        $this->hillcrest = Suburb::factory()->create(['name' => 'Hillcrest', 'postcode' => '3998', 'state' => 'VIC', 'latitude' => '-37.8200000', 'longitude' => '145.0200000']);
        $this->seller = User::factory()->create(['name' => 'Kate Seller']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function search(array $attributes = [], bool $open = false, ?Suburb $suburb = null): BuyerSearch
    {
        $user = User::factory()->create();
        if ($open) {
            BuyerProfile::query()->create(['user_id' => $user->id, 'open_to_contact' => true]);
        }
        $search = BuyerSearch::query()->create([
            'user_id' => $user->id,
            'storefront_id' => Storefront::query()->where('is_house', true)->value('id'),
            'property_types' => [],
            'token' => Str::random(48),
            'confirmed_at' => now()->subDay(),
            'frequency' => 'weekly',
            ...$attributes,
        ]);
        $search->suburbs()->sync([($suburb ?? $this->seaview)->id]);
        app(MatchScores::class)->searchChanged($search); // as every real path does once suburbs are set

        return $search;
    }

    /** @param array<string, mixed> $attributes */
    private function listing(array $attributes = [], string $package = 'plus'): Listing
    {
        return Listing::factory()->create([
            'agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listed_at' => now(),
            'suburb_id' => $this->seaview->id, 'suburb_name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC',
            'latitude' => '-37.8000000', 'longitude' => '145.0000000', 'property_type' => 'house',
            'price_min' => 1_000_000, 'price_max' => 1_000_000, 'price_display' => '$1,000,000', 'bedrooms' => 3, 'features' => [],
            'seller_package_id' => SellerPackage::query()->where('slug', $package)->value('id'),
            ...$attributes,
        ]);
    }

    private function dispatch(): void
    {
        $this->artisan('soldly:outbox:dispatch')->assertSuccessful();
    }

    public function test_scores_are_kept_fresh_as_listings_and_searches_change(): void
    {
        $search = $this->search(['max_price' => 1_200_000]);
        $other = $this->search(['property_types' => ['unit']]);
        $listing = $this->listing();
        $this->dispatch();

        $score = MatchScore::query()->sole();
        $this->assertSame($search->id, $score->buyer_search_id);
        $this->assertContains('Within your budget', (array) $score->reasons);

        // The other buyer widens their search: now they match too.
        $other->forceFill(['property_types' => []])->save();
        $this->dispatch();
        $this->assertSame(2, MatchScore::query()->where('listing_id', $listing->id)->count());

        // A search that stops, and a listing that is withdrawn, leave no scores behind.
        $search->forceFill(['stopped_at' => now()])->save();
        $this->dispatch();
        $this->assertSame(1, MatchScore::query()->count());
        $listing->forceFill(['status' => ListingStatus::Withdrawn])->save();
        $this->dispatch();
        $this->assertSame(0, MatchScore::query()->count());

        // A new search finds homes already live.
        $this->listing();
        $this->dispatch();
        $new = $this->search();
        $this->dispatch();
        $this->assertTrue(MatchScore::query()->where('buyer_search_id', $new->id)->exists());
        $new->delete();
        $this->assertFalse(MatchScore::query()->where('buyer_search_id', $new->id)->exists());
    }

    public function test_demand_counts_close_and_partial_matches_once_per_buyer(): void
    {
        foreach (range(1, 3) as $i) {
            $this->search(['property_types' => ['house'], 'max_price' => 1_200_000, 'min_bedrooms' => 3]);
        }
        foreach (range(1, 3) as $i) {
            $this->search([], false, $this->hillcrest); // nearby only: a partial match
        }
        $twice = $this->search();
        BuyerSearch::query()->create(['user_id' => $twice->user_id, 'property_types' => [], 'token' => Str::random(48), 'confirmed_at' => now()])->suburbs()->sync([$this->seaview->id]);

        $counts = app(DemandCounter::class)->forProperty($this->seaview, PropertyType::House, 3, 1_000_000);
        $this->assertSame(['strong' => 4, 'partial' => 3, 'total' => 7], $counts);

        $display = app(DemandCounter::class)->forDisplay($this->seaview, PropertyType::House, 3, 1_000_000);
        $this->assertSame(7, $display['count']);
        $this->assertSame(4, $display['strong']);
        $this->assertSame(3, $display['partial']);
    }

    public function test_a_lower_price_guide_hint_appears_when_it_reaches_three_more_buyers(): void
    {
        $this->search(['max_price' => 1_000_000]);
        foreach (range(1, 3) as $i) {
            $this->search(['max_price' => 850_000]);
        }

        $demand = app(DemandCounter::class)->listingDisplay($this->listing(['price_min' => 1_000_000, 'price_max' => 1_000_000]));
        $this->assertNull($demand['count'], 'one buyer is never shown as a number');
        $this->assertSame(['price' => 900_000, 'extra' => 3], $demand['hint']);
    }

    public function test_the_seller_sees_demand_and_sends_to_opted_in_close_matches_only(): void
    {
        $listing = $this->listing();
        $close = [];
        foreach (range(1, 3) as $i) {
            $close[] = $this->search(['property_types' => ['house'], 'max_price' => 1_200_000], true);
        }
        $quiet = $this->search(['property_types' => ['house'], 'max_price' => 1_200_000]);               // not opted in
        $partial = $this->search([], true, $this->hillcrest);                                             // scores under 70
        $stopped = $this->search(['property_types' => ['house']], true);
        BuyerProfile::query()->where('user_id', $stopped->user_id)->update(['emails_stopped_at' => now()]); // stopped all emails
        $busy = $this->search(['property_types' => ['house']], true);                                      // already had 3 this week
        foreach (range(1, 3) as $i) {
            $elsewhere = $this->listing(['price_min' => 2_000_000, 'price_max' => 2_000_000]);
            BuyerInvitation::query()->create(['listing_id' => $elsewhere->id, 'user_id' => $busy->user_id, 'kind' => 'invite', 'score' => 90, 'token' => Str::random(32),
                'sent_at' => now()->subDays(2), 'status' => 'sent']);
        }

        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listings.0.buyers.send.kind', 'invite')
            ->where('listings.0.buyers.send.allowed', true));
        $panel = app(Invitations::class)->panel($listing);
        $this->assertSame(3, $panel['send']['audience']);
        $this->assertNotNull($panel['demand']['count']);

        $this->post("/seller/listings/{$listing->public_id}/buyers/invite")->assertSessionHas('status', 'Your home went to 3 matched buyers. Replies come to your inbox.');
        foreach ($close as $search) {
            Notification::assertSentTo($search->user, HomeForYou::class);
        }
        foreach ([$quiet, $partial, $stopped, $busy] as $search) {
            Notification::assertNotSentTo($search->user, HomeForYou::class);
        }
        $this->assertTrue(AuditLog::query()->where('event', 'buyer_invitations.sent')->exists());

        // Each buyer hears about a home once.
        $this->post("/seller/listings/{$listing->public_id}/buyers/invite")->assertSessionHas('status', 'No new matched buyers to send to right now. We will keep matching as buyers join.');
        $this->assertSame(3, BuyerInvitation::query()->where('listing_id', $listing->id)->count());

        // Another seller can't send for this listing.
        $this->actingAs(User::factory()->create())->post("/seller/listings/{$listing->public_id}/buyers/invite")->assertForbidden();
    }

    public function test_the_buyer_replies_and_only_then_the_seller_learns_who_they_are(): void
    {
        $listing = $this->listing();
        $search = $this->search(['property_types' => ['house']], true);
        $search->user->forceFill(['name' => 'Bea Buyer', 'email' => 'bea@buyer.test'])->save();
        app(Invitations::class)->send($listing, 'invite', $this->seller);
        $invitation = BuyerInvitation::query()->sole();
        $this->assertSame(0, Enquiry::acrossAgencies()->count());

        $this->get('/homes-for-you/'.$invitation->token)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('buyer/home-for-you')->where('kind', 'invite')->where('home.address', $listing->displayAddress()));
        $this->assertSame('opened', $invitation->fresh()?->status);
        $this->assertSame(['sent' => 1, 'opened' => 1, 'replied' => 0], app(Invitations::class)->stats($listing, 'invite'));

        $this->post('/homes-for-you/'.$invitation->token.'/reply', ['message' => 'Can we see it Saturday?', 'phone' => '0412 345 678'])->assertSessionHas('status');
        $enquiry = Enquiry::acrossAgencies()->sole();
        $this->assertSame('bea@buyer.test', $enquiry->email);
        $this->assertStringContainsString('Can we see it Saturday?', (string) $enquiry->message);
        $this->assertSame('replied', $invitation->fresh()?->status);
        $this->assertSame($enquiry->id, $invitation->fresh()?->enquiry_id);

        // Stop homes from sellers.
        $this->get('/homes-for-you/'.$invitation->token.'/stop')->assertInertia(fn (AssertableInertia $page) => $page->component('buyer/home-for-you-stopped'));
        $this->assertFalse(BuyerProfile::query()->where('user_id', $search->user_id)->value('open_to_contact'));
        $this->get('/homes-for-you/'.str_repeat('a', 32))->assertNotFound();
    }

    public function test_previews_wait_for_the_legal_checks_and_hide_the_street_address(): void
    {
        $nsw = Suburb::factory()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW', 'latitude' => '-33.8000000', 'longitude' => '151.2800000']);
        $draft = $this->listing(['status' => ListingStatus::Draft, 'suburb_id' => $nsw->id, 'suburb_name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW',
            'latitude' => '-33.8000000', 'longitude' => '151.2800000']);
        $this->search([], true, $nsw);
        $check = app(Invitations::class)->check($draft, 'preview');
        $this->assertFalse($check['allowed']);
        $this->assertStringContainsString('legal checklist', (string) $check['reason']);

        $vic = $this->listing(['status' => ListingStatus::Draft, 'street_number' => '12', 'street_name' => 'Ocean St']);
        foreach (range(1, 3) as $i) {
            $this->search(['property_types' => ['house']], true);
        }
        config(['buyers.invitations.preview_weekly_cap' => 2]);
        $this->assertSame(['allowed' => false, 'reason' => 'Invite buyers once the home is live. Before then, send a preview.'], app(Invitations::class)->check($vic, 'invite'));

        // Each preview is offered to Listing Loop too; only agencies that connected it take part (Sprint 13.5).
        $this->mock(ListingLoopPreviews::class)->shouldReceive('queue')->once()->andReturn(false);
        $this->actingAs($this->seller)->post("/seller/listings/{$vic->public_id}/buyers/preview")->assertSessionHas('status', 'Your preview went to 2 matched buyers. Replies come to your inbox.');
        $this->assertSame(ListingStatus::Draft, $vic->fresh()?->status);
        $preview = BuyerInvitation::query()->where('kind', 'preview')->firstOrFail();
        $this->get('/homes-for-you/'.$preview->token)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('kind', 'preview')->where('home.address', 'Seaview VIC 3999')->where('home.url', null));
        $this->assertSame(0, app(Invitations::class)->panel($vic)['send']['audience'], 'the weekly cap is reached');
    }

    public function test_essentials_sellers_and_starter_agencies_see_counts_only(): void
    {
        $listing = $this->listing([], 'essentials');
        $panel = app(Invitations::class)->panel($listing);
        $this->assertFalse($panel['send']['allowed']);
        $this->assertSame('Sending your home to matched buyers comes with the Plus and Assisted packages.', $panel['send']['reason']);
        $this->actingAs($this->seller)->post("/seller/listings/{$listing->public_id}/buyers/invite")->assertSessionHasErrors('invitations');

        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', 'starter')->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        $agencyListing = $this->listing(['agency_id' => $agency->id, 'seller_id' => null]);
        $this->assertSame('Sending homes to matched buyers comes with the Pro and Network plans.', app(Invitations::class)->check($agencyListing, 'invite')['reason']);

        foreach (range(1, 3) as $i) {
            $this->search(['max_price' => 900_000]);
        }
        $this->actingAs($principal)->get('/agency/demand')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/demand')
            ->has('listings', 1)
            ->where('listings.0.send.allowed', false)
            ->where('suburbs.0.name', 'Seaview VIC 3999')
            ->where('suburbs.0.total', 3)
            ->where('suburbs.0.bands.750_1000', 3)
            ->where('suburbs.0.bands.1000_1500', null));
    }

    public function test_the_studio_and_privacy_policy_explain_demand_and_matching(): void
    {
        $listing = $this->listing();
        $this->actingAs($this->seller)->get("/seller/listings/{$listing->public_id}/edit")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('demand.threshold', 3)->where('demand.count', null));
        $this->get('/privacy')->assertOk();
    }
}
