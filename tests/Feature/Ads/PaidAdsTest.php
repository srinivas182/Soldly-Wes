<?php

namespace Tests\Feature\Ads;

use App\Domain\Ads\AdCampaign;
use App\Domain\Ads\Ads;
use App\Domain\Ads\Notifications\AdWaiting;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ai\NoAiClient;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Models\ContactConsent;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketplace\SellerReports;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 33.8: paid ads for listings and agents, approved before anything is spent. */
class PaidAdsTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'http://geelong.stores.soldly.test';

    private const META = 'https://graph.facebook.test/v21.0';

    private Agency $agency;

    private User $principal;

    private User $sam;

    private Listing $listing;

    /** @var list<array{url: string, data: array<string, mixed>}> */
    private array $meta = [];

    /** @var list<array{url: string, data: array<string, mixed>, headers: array<string, mixed>}> */
    private array $google = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test', 'mail.from.address' => 'hello@soldly.test', 'inbox.inbound_domain' => 'in.soldly.test',
            'ads.meta.base_url' => self::META, 'ads.meta.account_id' => '', 'ads.meta.token' => '', 'ads.meta.page_id' => '']);
        Storage::fake(config('filesystems.default'));
        Notification::fake();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->app->instance(AiClient::class, new NoAiClient);
        Carbon::setTestNow(Carbon::parse('2027-05-03 10:00', 'Australia/Sydney'));
        Http::fake(function (HttpRequest $r) {
            if (str_starts_with($r->url(), self::META)) {
                $this->meta[] = ['url' => substr($r->url(), strlen(self::META)), 'data' => $r->data()];
                $path = (string) parse_url($r->url(), PHP_URL_PATH);

                return match (true) {
                    str_ends_with($path, '/insights') => Http::response(['data' => [['reach' => '5200', 'impressions' => '9100', 'clicks' => '140', 'spend' => '120.50']]]),
                    str_ends_with($path, '/adimages') => Http::response(['images' => ['bytes' => ['hash' => 'h1']]]),
                    default => Http::response(['id' => (string) (1000 + count($this->meta)), 'success' => true]),
                };
            }

            if ($r->url() === 'https://oauth2.googleapis.com/token') {
                return Http::response(['access_token' => 'ya29']);
            }
            if (str_starts_with($r->url(), 'https://googleads.test/v18/customers/1234567890/')) {
                $this->google[] = ['url' => substr($r->url(), strlen('https://googleads.test/v18/customers/1234567890/')), 'data' => $r->data(), 'headers' => $r->headers()];

                return str_ends_with($r->url(), 'googleAds:search')
                    ? Http::response(['results' => [['metrics' => ['impressions' => '4000', 'clicks' => '60', 'costMicros' => '45250000']]]])
                    : Http::response(['results' => [['resourceName' => 'customers/1234567890/x/'.count($this->google)]]]);
            }

            return Http::response(['id' => 'ii_1']);
        });
        $this->agency = Agency::factory()->create(['name' => 'Real Estate Geelong', 'licence_state' => 'VIC', 'stripe_customer_id' => 'cus_1']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Real Estate Geelong', 'slug' => 'geelong']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Jess Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $suburb = Suburb::query()->create(['name' => 'Geelong', 'postcode' => '3220', 'state' => 'VIC', 'slug' => 'geelong-vic-3220', 'latitude' => '-38.1499', 'longitude' => '144.3617']);
        $this->listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => null, 'status' => ListingStatus::Active, 'listed_at' => now(), 'lead_agent_id' => $this->sam->id,
            'street_number' => '12', 'street_name' => 'Bay St', 'suburb_name' => 'Geelong', 'suburb_id' => $suburb->id, 'state' => 'VIC', 'postcode' => '3220', 'headline' => 'Light-filled family home by the bay']);
        app(Settings::class)->set('ads.margin_percent', 15);
        config(['services.stripe.secret' => 'sk_test']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function promote(): AdCampaign
    {
        $this->actingAs($this->sam)->post('/agent/ads', ['listing' => $this->listing->public_id])->assertRedirect();

        return AdCampaign::query()->latest('id')->firstOrFail();
    }

    private function metaReady(): void
    {
        config(['ads.meta.account_id' => 'act_123', 'ads.meta.token' => 'EAAB', 'ads.meta.page_id' => '555']);
    }

    public function test_promote_makes_a_draft_with_ai_words_and_brand_pictures_in_every_size(): void
    {
        $this->app->instance(AiClient::class, new FakeAiClient([(string) json_encode(['headline' => 'Bayside living in Geelong', 'text' => 'Three bedrooms, two minutes to the water.',
            'description' => 'Book an inspection', 'long_headline' => 'Bayside home in Geelong: book an inspection'])]));
        $ad = $this->promote();
        $this->assertSame(['buyers', 'draft', 300, 15, 15.0], [$ad->goal, $ad->status, intdiv($ad->budget_cents, 100), $ad->audience['radius_km'], (float) $ad->margin_percent]);
        $this->assertSame('Bayside living in Geelong', $ad->creative['headline']);
        $this->assertSame(['square', 'portrait', 'story', 'link'], array_keys($ad->creative['images']));
        $this->assertEqualsWithDelta(-38.1499, $ad->audience['centre']['lat'] ?? 0, 0.001);
        /** @var FakeAiClient $ai */
        $ai = app(AiClient::class);
        $this->assertStringContainsString('never state a price other than the one given', $ai->calls[0]['system']);
        $this->assertStringContainsString('no mention of families', $ai->calls[0]['system']); // housing ads: no "who it suits"

        $this->get("/ad-images/{$ad->token}/square.jpg")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->sam)->get("/agent/ads/{$ad->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agent/ad')->where('ad.creative.images.square', url("/ad-images/{$ad->token}/square.jpg"))->where('can_approve', false));

        // Edits: budget must cover at least $5 a day on each platform; radius stays 15 km or more.
        $edit = ['budget' => 50, 'starts_on' => '2027-05-04', 'ends_on' => '2027-05-31', 'platforms' => ['meta', 'google'], 'headline' => 'By the bay', 'text' => 'See it Saturday.',
            'description' => '', 'radius_km' => 15, 'retarget' => true, 'contacts' => true];
        $this->actingAs($this->sam)->put("/agent/ads/{$ad->id}", $edit)->assertSessionHasErrors('budget');
        $this->actingAs($this->sam)->put("/agent/ads/{$ad->id}", [...$edit, 'budget' => 400, 'radius_km' => 10])->assertSessionHasErrors('radius_km');
        $this->actingAs($this->sam)->put("/agent/ads/{$ad->id}", [...$edit, 'budget' => 400])->assertSessionHasNoErrors();
        $this->assertSame([40000, 'By the bay', ['meta', 'google']], [$ad->refresh()->budget_cents, $ad->creative['headline'], $ad->platforms]);
    }

    public function test_nothing_runs_until_a_principal_approves_and_it_runs_on_meta_with_hashed_contacts(): void
    {
        $this->metaReady();
        $bea = Contact::query()->create(['agency_id' => $this->agency->id, 'name' => 'Bea', 'email' => 'Bea@Buyer.test', 'kind' => 'buyer', 'source' => 'manual', 'agent_id' => $this->sam->id]);
        ContactConsent::query()->create(['contact_id' => $bea->id, 'purpose' => 'marketing', 'channel' => null, 'source' => 'manual', 'given_at' => now()]);
        Contact::query()->create(['agency_id' => $this->agency->id, 'name' => 'Nora', 'email' => 'nora@x.test', 'kind' => 'buyer', 'source' => 'manual']); // no consent
        $ad = $this->promote();

        $this->actingAs($this->sam)->post("/agent/ads/{$ad->id}/submit")->assertSessionHas('status');
        $this->assertSame('waiting', $ad->refresh()->status);
        $this->assertSame([], $this->meta); // nothing sent to Meta yet
        Notification::assertSentTo($this->principal, AdWaiting::class);
        $this->actingAs($this->sam)->post("/agent/ads/{$ad->id}/approve")->assertForbidden();

        $this->actingAs($this->principal)->get('/agency/ads')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agency/ads')->where('ads.0.status', 'waiting'));
        $this->actingAs($this->principal)->post("/agency/ads/{$ad->id}/approve")->assertSessionHas('status');
        $ad->refresh();
        $this->assertSame(['live', false, 'soldly'], [$ad->status, $ad->test_mode, $ad->account]);
        $paths = array_column($this->meta, 'url');
        $this->assertSame(['/act_123/campaigns', '/act_123/customaudiences', '/1002/users', '/act_123/adsets', '/act_123/adimages', '/act_123/adcreatives', '/act_123/ads'], $paths);
        $campaign = $this->meta[0]['data'];
        $this->assertSame('["HOUSING"]', $campaign['special_ad_categories']);
        $this->assertSame([[hash('sha256', 'bea@buyer.test')]], json_decode((string) $this->meta[2]['data']['payload'], true)['data']); // only the consenting contact, hashed
        $targeting = json_decode((string) $this->meta[3]['data']['targeting'], true);
        $this->assertSame(15, $targeting['geo_locations']['custom_locations'][0]['radius']);
        $this->assertSame(30000, $this->meta[3]['data']['lifetime_budget']);
        $this->assertStringEndsWith('/go/'.$ad->token, json_decode((string) $this->meta[5]['data']['object_story_spec'], true)['link_data']['link']);

        // Results come back hourly; spend plus margin goes on the invoice once.
        app(Ads::class)->sync();
        $this->assertSame(['reach' => 5200, 'impressions' => 9100, 'clicks' => 140, 'spend_cents' => 12050], $ad->refresh()->results);
        $this->assertSame(1, app(Ads::class)->bill('2027-05'));
        $this->assertSame(0, app(Ads::class)->bill('2027-05'));
        $this->assertSame([12050, 1808], [(int) DB::table('ad_charges')->value('spend_cents'), (int) DB::table('ad_charges')->value('margin_cents')]);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/invoiceitems') && (int) $r['amount'] === 13858);

        // Pause stops spending.
        $this->actingAs($this->sam)->post("/agent/ads/{$ad->id}/running", ['running' => false])->assertSessionHas('status');
        $this->assertSame(['paused', ['status' => 'PAUSED']], [$ad->refresh()->status, end($this->meta)['data']]);
    }

    public function test_until_the_accounts_are_approved_ads_run_in_test_mode(): void
    {
        $ad = $this->promote();
        $this->actingAs($this->principal)->post("/agency/ads/{$ad->id}/submit"); // a principal's own submit approves
        $this->assertSame(['live', true], [$ad->refresh()->status, $ad->test_mode]);
        $this->assertSame([], $this->meta);
        app(Ads::class)->sync();
        $this->assertSame(0, app(Ads::class)->bill('2027-05'));
        $this->actingAs($this->principal)->get('/agency/ads')->assertInertia(fn (AssertableInertia $page) => $page->where('soldly_ready.meta', false)->where('ads.0.test_mode', true));
    }

    public function test_people_from_the_ad_are_counted_through_to_enquiries_and_the_vendor_report(): void
    {
        $this->metaReady();
        $ad = $this->promote();
        $this->actingAs($this->principal)->post("/agency/ads/{$ad->id}/approve");
        app(Ads::class)->sync();
        auth()->logout();

        $this->get(self::SITE.'/go/'.$ad->token)->assertRedirect(Storefront::query()->sole()->url(app(PublicListings::class)->path($this->listing)));
        $this->assertSame(1, $ad->refresh()->landed);
        $this->withSession(['ad_ref' => $ad->id]);
        app(ListingEnquiries::class)->receive($this->listing, ['name' => 'Bea', 'email' => 'bea@x.test', 'phone' => '0412 345 678', 'message' => 'Hi'], EnquirySource::Storefront);
        $this->assertSame(1, $ad->refresh()->enquiries);

        $results = app(Ads::class)->forListing($this->listing->id);
        $this->assertSame(['reach' => 5200, 'clicks' => 140, 'landed' => 1, 'enquiries' => 1, 'spend_cents' => 13858, 'cost_per_enquiry_cents' => 13858], array_intersect_key($results ?? [], array_flip(['reach', 'clicks', 'landed', 'enquiries', 'spend_cents', 'cost_per_enquiry_cents'])));
        $report = app(SellerReports::class)->build($this->listing, now()->startOfWeek(), false);
        $this->assertSame([5200, 140, 1], [$report->figures['ad_reach'] ?? null, $report->figures['ad_clicks'] ?? null, $report->figures['ad_enquiries'] ?? null]);
    }

    public function test_an_agency_can_use_its_own_meta_account_and_hq_sets_the_margin(): void
    {
        $this->actingAs($this->sam)->put('/agency/ad-accounts/meta', ['account_id' => 'act_99999', 'token' => 'OWN', 'page_id' => '77777'])->assertForbidden();
        $this->actingAs($this->principal)->put('/agency/ad-accounts/meta', ['account_id' => 'act_99999', 'token' => 'OWN', 'page_id' => '77777'])->assertSessionHas('status');
        $this->assertNotSame('OWN', DB::table('ad_accounts')->value('credentials')); // stored encrypted

        $ad = $this->promote();
        $this->actingAs($this->principal)->post("/agency/ads/{$ad->id}/approve");
        $this->assertSame(['own', false], [$ad->refresh()->account, $ad->test_mode]);
        $this->assertSame('/act_99999/campaigns', $this->meta[0]['url']);
        app(Ads::class)->sync();
        $this->assertSame(0, app(Ads::class)->bill('2027-05')); // the platform bills them directly

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/ads')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('admin/ads')->where('ads.0.account', 'own'));
        $this->actingAs($this->principal)->get('/admin/ads')->assertForbidden();
        $this->actingAs($admin)->put('/admin/ads/margin', ['margin' => 12.5])->assertSessionHas('status');
        $this->assertSame(12.5, app(Ads::class)->margin());
    }

    public function test_google_display_ads_run_around_the_suburb_with_a_daily_budget(): void
    {
        config(['ads.google' => ['base_url' => 'https://googleads.test/v18', 'customer_id' => '123-456-7890', 'manager_id' => '', 'developer_token' => 'dev', 'client_id' => 'cid',
            'client_secret' => 'cs', 'refresh_token' => 'rt', 'business_name' => 'Soldly']]);
        $ad = $this->promote();
        $ad->forceFill(['platforms' => ['google'], 'budget_cents' => 28000])->save(); // 14 days: $20 a day
        $this->actingAs($this->principal)->post("/agency/ads/{$ad->id}/approve");

        $this->assertSame(['campaignBudgets:mutate', 'campaigns:mutate', 'campaignCriteria:mutate', 'adGroups:mutate', 'assets:mutate', 'assets:mutate', 'adGroupAds:mutate'], array_column($this->google, 'url'));
        $this->assertSame('20000000', $this->google[0]['data']['operations'][0]['create']['amountMicros']);
        $this->assertSame(-38149900, $this->google[2]['data']['operations'][0]['create']['proximity']['geoPoint']['latitudeInMicroDegrees']);
        $this->assertSame(['dev'], $this->google[0]['headers']['developer-token']);
        $this->assertSame(['live', false], [$ad->refresh()->status, $ad->test_mode]);
        app(Ads::class)->sync();
        $this->assertSame(['reach' => 0, 'impressions' => 4000, 'clicks' => 60, 'spend_cents' => 4525], $ad->refresh()->results);
    }
}
