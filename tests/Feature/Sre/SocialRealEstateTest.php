<?php

namespace Tests\Feature\Sre;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Api\ApiClients;
use App\Domain\Api\Webhooks\WebhookDelivery;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Seller\Checkout\SellerCheckout;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Sre\SreEvents;
use App\Domain\Sre\SreMembership;
use App\Domain\Sre\SreMemberships;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\PortalSelection;
use App\Domain\Syndication\PortalStatus;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\PortalSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

class SocialRealEstateTest extends BillingTestCase
{
    private Agency $agency;

    private User $principal;

    private Portal $sre;

    /** @var array<string, array<string, mixed>> */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'soldly.domains.storefront_base' => 'stores.soldly.test',
            'sre.base_url' => 'https://sre.test', 'sre.client_id' => 'soldly', 'sre.client_secret' => 'sre-secret',
            'sre.events_secret' => 'events-secret', 'sre.webhook_url' => 'https://sre.test/api/partner/v1/soldly/events',
        ]);
        Notification::fake();
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => ['93.184.216.34']));
        $this->seed(PortalSeeder::class);
        $this->sre = Portal::query()->where('key', 'socialrealestate')->firstOrFail();
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'licence_verified_at' => now()]);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->accounts['sre_1'] = $this->account('sre_1', true);

        $accounts = &$this->accounts;
        Http::fake(function (HttpRequest $request) use (&$accounts) {
            $url = $request->url();

            return match (true) {
                str_starts_with($url, 'https://sre.test/oauth/token') => $request['grant_type'] === 'authorization_code'
                    ? ($request['code_verifier'] !== '' && $request['code'] === 'good-code' ? Http::response(['access_token' => 'user-token']) : Http::response([], 400))
                    : Http::response(['access_token' => 'server-token', 'expires_in' => 3600]),
                $url === 'https://sre.test/api/partner/v1/me' => Http::response(['account_id' => 'sre_1', 'type' => 'agency', 'name' => 'Harbour on SRE']),
                str_starts_with($url, 'https://sre.test/api/partner/v1/accounts/') => isset($accounts[basename($url)]) ? Http::response($accounts[basename($url)]) : Http::response([], 404),
                str_starts_with($url, 'https://sre.test/api/partner/v1/soldly/events') => Http::response('', 202),
                str_starts_with($url, 'https://api.stripe.com/v1/coupons/') => Http::response(['error' => ['message' => 'No such coupon']], 404),
                default => Http::response(['id' => 'ok']),
            };
        });
        $this->artisan('soldly:sre:install')->assertSuccessful();
    }

    /**
     * @return array<string, mixed>
     */
    private function account(string $id, bool $paid, string $status = 'active'): array
    {
        return ['account_id' => $id, 'type' => 'agency', 'name' => 'Harbour on SRE', 'plan' => ['code' => $paid ? 'agency_pro' : 'free', 'name' => $paid ? 'Agency Pro' : 'Free', 'paid' => $paid, 'status' => $status, 'renews_at' => '2027-01-09'], 'listing_quota' => ['used' => 3, 'limit' => 50]];
    }

    private function link(): SreMembership
    {
        $this->actingAs($this->principal)->get('/agency/socialrealestate/connect')->assertRedirect();
        $state = (string) session('sre_link.state');

        $this->actingAs($this->principal)->get('/agency/socialrealestate/callback?code=good-code&state='.$state)->assertRedirect('/agency/portals');

        return SreMembership::query()->sole();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = []): Listing
    {
        $listing = Listing::factory()->create([
            'agency_id' => $this->agency->id, 'seller_id' => null, 'status' => ListingStatus::Active, 'listed_at' => now(),
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095',
            'headline' => 'Sunny home', 'description' => 'Three bedrooms close to the beach, with a north-facing deck.', 'price_mode' => 'exact', 'price_min' => 1500000, 'price_max' => null, ...$attributes,
        ]);
        ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => 'p.jpg', 'variant_paths' => ['large' => 'p-l.jpg'], 'position' => 1, 'is_hero' => true, 'checks' => []]);

        return $listing;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function event(array $event, string $id): TestResponse
    {
        $body = (string) json_encode($event);
        $t = time();

        return $this->call('POST', '/api/v1/partners/sre/events', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_SOLDLY_SIGNATURE' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, 'events-secret'),
            'HTTP_SOLDLY_EVENT_ID' => $id,
        ], $body);
    }

    public function test_socialrealestate_is_the_first_portal_and_installs_its_partner_client_and_webhook(): void
    {
        $this->assertSame('socialrealestate', Portal::query()->orderBy('sort_order')->value('key'));
        $client = SreMemberships::apiClient();
        $this->assertNotNull($client);
        $this->assertNull($client->agency_id);
        $this->assertSame(['listings:read', 'listings:changes', 'listings:status', 'webhooks', 'referrers'], $client->scopes);
        $this->assertSame('https://sre.test/api/partner/v1/soldly/events', DB::table('webhook_endpoints')->where('api_client_id', $client->id)->value('url'));
    }

    public function test_an_agency_links_its_account_with_pkce_and_becomes_a_member(): void
    {
        $this->actingAs($this->principal)->get('/agency/socialrealestate/connect')
            ->assertRedirect()->assertRedirectContains('https://sre.test/oauth/authorize?')->assertRedirectContains('code_challenge_method=S256');

        // A forged state is refused.
        $this->actingAs($this->principal)->get('/agency/socialrealestate/callback?code=good-code&state=wrong')->assertSessionHas('status', 'That sign-in link has expired. Please connect socialrealestate.ai again.');
        $this->assertSame(0, SreMembership::query()->count());

        $membership = $this->link();
        $this->assertSame('sre_1', $membership->account_id);
        $this->assertTrue($membership->isMember());
        $this->assertTrue(DB::table('api_client_grants')->where('agency_id', $this->agency->id)->exists());

        $this->actingAs($this->principal)->get('/agency/portals')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('portals.0.key', 'socialrealestate')->where('sre.member', true)->where('sre.agency_percent', 20));

        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get('/agency/socialrealestate/connect')->assertForbidden();
    }

    public function test_members_listings_go_to_sre_by_default_and_others_are_invited_to_join(): void
    {
        $listing = $this->listing(['status' => ListingStatus::PendingApproval, 'listed_at' => null]);
        $this->assertNotContains('socialrealestate', array_map(fn (Portal $p) => $p->key, app(PortalStatus::class)->defaults($listing)));

        // Ticked anyway by a non-member: it waits with an invitation.
        app(PortalSelection::class)->ensure($listing, ['socialrealestate']);
        $listing->moveTo(ListingStatus::Active);
        $state = ListingPortalState::query()->where('portal_id', $this->sre->id)->sole();
        $this->assertSame(PortalListingStatus::Queued, $state->status);
        $this->assertStringContainsString('Only members on a paid socialrealestate.ai plan', (string) DB::table('portal_deliveries')->where('portal_id', $this->sre->id)->latest('id')->value('message'));
        $this->assertSame(0, WebhookDelivery::query()->count());

        $this->link();
        $other = $this->listing(['status' => ListingStatus::PendingApproval, 'listed_at' => null]);
        $this->assertContains('socialrealestate', array_map(fn (Portal $p) => $p->key, app(PortalStatus::class)->defaults($other)));

        SendToPortal::dispatchSync($state->id);
        $listing->forceFill(['headline' => 'Sunny family home'])->save();
        $this->assertSame(PortalListingStatus::Sending, $state->fresh()?->status);
        $delivery = WebhookDelivery::query()->latest('id')->firstOrFail();
        $this->assertSame('listing.updated', $delivery->event_type);
        $this->assertSame('delivered', $delivery->status);

        // SRE reports back through the status endpoint.
        $client = SreMemberships::apiClient();
        $this->assertNotNull($client);
        $token = app(ApiClients::class)->rotate($client, $this->principal);
        $access = $this->postJson('/api/v1/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $client->client_id, 'client_secret' => $token])->json('access_token');
        $this->withToken((string) $access)->postJson('/api/v1/listings/'.$listing->public_id.'/portal-status', ['status' => 'live', 'ad_url' => 'https://sre.test/l/1'])->assertOk();
        $this->assertSame(PortalListingStatus::Live, $state->fresh()?->status);
    }

    public function test_signed_events_change_plans_and_bring_enquiries_and_statistics(): void
    {
        $membership = $this->link();
        $listing = $this->listing();

        $this->call('POST', '/api/v1/partners/sre/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_SOLDLY_SIGNATURE' => 't='.time().',v1='.str_repeat('a', 64), 'HTTP_SOLDLY_EVENT_ID' => 'e0'], '{}')->assertStatus(401);
        $this->assertFalse(SreEvents::verify('{}', 't=1,v1='.hash_hmac('sha256', '1.{}', 'events-secret'), 'events-secret', 1000)); // too old

        $this->event(['type' => 'enquiry.created', 'data' => ['listing_id' => $listing->public_id, 'name' => 'Bea Buyer', 'email' => 'bea@example.com', 'message' => 'Is it still available?']], 'e1')
            ->assertOk()->assertJsonPath('result', 'enquiry_saved');
        $this->event(['type' => 'enquiry.created', 'data' => ['listing_id' => $listing->public_id, 'name' => 'Bea Buyer', 'email' => 'bea@example.com']], 'e1')->assertJsonPath('result', 'duplicate');
        $this->assertSame(1, Enquiry::acrossAgencies()->where('source', 'socialrealestate')->count());

        $this->event(['type' => 'listing.stats', 'data' => ['listing_id' => $listing->public_id, 'date' => '2026-12-08', 'views' => 120, 'saves' => 4]], 'e2')->assertJsonPath('result', 'stats_saved');
        $this->assertSame(120, (int) DB::table('listing_portal_stats')->value('views'));

        // Payment overdue: still a member for 7 days, then not.
        $this->event(['type' => 'account.plan_changed', 'data' => $this->account('sre_1', true, 'past_due')], 'e3')->assertJsonPath('result', 'updated');
        $this->assertTrue($membership->fresh()?->isMember());
        $this->travel(8)->days();
        $this->assertFalse($membership->fresh()?->isMember());
        $this->accounts['sre_1'] = $this->account('sre_1', true, 'past_due');
        $this->artisan('soldly:sre:check')->assertSuccessful();
        $this->assertFalse(DB::table('api_client_grants')->where('agency_id', $this->agency->id)->exists());

        // Back on a paid plan.
        $this->event(['type' => 'account.plan_changed', 'data' => $this->account('sre_1', true)], 'e4');
        $this->assertTrue($membership->fresh()?->isMember());
        $this->assertTrue(DB::table('api_client_grants')->where('agency_id', $this->agency->id)->exists());
    }

    public function test_agency_members_get_the_member_price_on_their_stripe_subscription(): void
    {
        $this->seed(AgencyPlanSeeder::class);
        app(AgencyBilling::class)->startTrial($this->agency, AgencyPlan::query()->where('slug', 'pro')->firstOrFail(), BillingInterval::Month);
        AgencySubscription::query()->where('agency_id', $this->agency->id)->update(['stripe_subscription_id' => 'sub_1', 'stripe_item_id' => 'si_1', 'status' => SubscriptionStatus::Active->value]);

        $membership = $this->link();
        $this->assertSame('sre-member-20', $membership->fresh()?->discount_coupon);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.stripe.com/v1/coupons' && $r['percent_off'] === 20 && $r['duration'] === 'forever');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.stripe.com/v1/subscriptions/sub_1' && $r['discounts'][0]['coupon'] === 'sre-member-20');

        // The admin changes the price; members move to the new coupon.
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->put('/admin/pricing/socialrealestate', ['agency_discount_percent' => 25, 'seller_discount_percent' => 10])->assertSessionHas('status', 'sre-saved');
        $this->assertSame('sre-member-25', $membership->fresh()?->discount_coupon);
        $this->actingAs($admin)->get('/admin/pricing')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sre.agency_discount_percent', 25)->where('sre.members', 1)->where('sre.rows.0.name', 'Harbour Realty'));

        // Disconnecting ends it.
        $this->actingAs($this->principal)->delete('/agency/socialrealestate')->assertRedirect('/agency/portals');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && $r->url() === 'https://api.stripe.com/v1/subscriptions/sub_1/discount');
        $this->assertSame(0, SreMembership::query()->count());
        $this->assertFalse(DB::table('api_client_grants')->where('agency_id', $this->agency->id)->exists());
    }

    public function test_private_seller_members_pay_less_on_soldlys_own_storefront(): void
    {
        $this->seed(SellerPackageSeeder::class);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $seller = User::factory()->create();
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id]);

        $quote = app(SellerCheckout::class)->quote($listing, 'plus', [], null);
        $this->assertSame(0, $quote['member_discount']);

        SreMembership::query()->create(['user_id' => $seller->id, 'account_id' => 'sre_9', 'paid' => true, 'plan_status' => 'active']);
        $quote = app(SellerCheckout::class)->quote($listing, 'plus', [], null);
        $this->assertSame((int) round(142450 * 0.15), $quote['member_discount']);
        $this->assertSame(142450 - (int) round(142450 * 0.15), $quote['total']);

        $this->actingAs($seller)->get('/seller/listings/'.$listing->public_id.'/package')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('member.member', true)->where('member.percent', 15));
        $this->actingAs($seller)->get('/seller')->assertInertia(fn (AssertableInertia $page) => $page->where('sre.member', true));
    }
}
