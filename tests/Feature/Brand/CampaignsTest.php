<?php

namespace Tests\Feature\Brand;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Campaigns\Campaigns;
use App\Domain\Campaigns\CampaignsConsumer;
use App\Domain\Campaigns\LetterboxOrders;
use App\Domain\Campaigns\Mail\CampaignEmail;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\Models\LetterboxOrder;
use App\Domain\Campaigns\Models\LetterboxPartner;
use App\Domain\Campaigns\Models\SocialAccount;
use App\Domain\Campaigns\Notifications\CampaignReady;
use App\Domain\Campaigns\Notifications\LetterboxNotice;
use App\Domain\Contact\Models\Contact;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Templates\MarketingData;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class CampaignsTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'http://harbour.stores.soldly.test';

    private Agency $agency;

    private User $principal;

    private User $sam;

    private User $alex;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost',
            'services.stripe.secret' => 'sk_test_123', 'campaigns.meta.graph' => 'https://graph.meta.test', 'campaigns.linkedin.api' => 'https://api.linkedin.test',
            'campaigns.meta.app_id' => 'app', 'campaigns.meta.app_secret' => 'secret']);
        Storage::fake('public');
        Storage::fake('local');
        Notification::fake();
        Mail::fake();
        // Wednesday 12 noon in Sydney: daytime, past the 10am send hour.
        Carbon::setTestNow(Carbon::parse('2027-02-10 01:00:00', 'UTC'));
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'licence_number' => '123456', 'licence_state' => 'NSW', 'status' => AgencyStatus::Active]);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour', 'primary_color' => '#0B3D2E']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $this->alex = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Alex Agent']);
        Http::fake([
            'graph.meta.test/*/photos' => Http::response(['id' => 'photo1', 'post_id' => 'page_post1']),
            'graph.meta.test/*/media_publish' => Http::response(['id' => 'ig_post1']),
            'graph.meta.test/*/media' => Http::response(['id' => 'container1']),
            'api.linkedin.test/v2/ugcPosts' => Http::response(['id' => 'urn:li:share:1'], 201, ['x-restli-id' => 'urn:li:share:1']),
            'api.stripe.com/v1/checkout/sessions/*' => Http::response(['id' => 'cs_lb', 'payment_status' => 'paid']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_lb', 'url' => 'https://checkout.stripe.test/cs_lb']),
            '*' => Http::response([], 404),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = []): Listing
    {
        $listing = Listing::factory()->create([
            'agency_id' => $this->agency->id, 'seller_id' => null, 'lead_agent_id' => $this->sam->id, 'status' => ListingStatus::Active, 'listing_type' => ListingType::Sale,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'street_number' => '12', 'street_name' => 'Harbour St',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'display_street_address' => true, 'headline' => 'Sunny home near the beach',
            'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1, 'price_mode' => 'exact', 'price_min' => 1500000, 'price_max' => null, ...$attributes,
        ]);
        // The marketing pieces campaigns use: a square social image and the letterbox pieces.
        $store = app(MediaStore::class);
        foreach ([['social', 'square-just_listed'], ['social', 'square-sold'], ['postcard', 'just_listed'], ['dl_flyer', 'just_listed']] as [$kind, $variant]) {
            $path = "marketing/{$listing->public_id}/{$kind}-{$variant}";
            $store->put($path, 'bytes-'.$variant, 'image/jpeg');
            DB::table('listing_marketing_assets')->insert(['listing_id' => $listing->id, 'kind' => $kind, 'variant' => $variant, 'path' => $path, 'mime_type' => 'image/jpeg', 'version' => 'v1', 'generated_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }

        return $listing;
    }

    private function contact(string $name, string $kind = 'buyer', bool $consent = true): Contact
    {
        $c = Contact::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).'@people.test', 'kind' => $kind, 'source' => 'test']);
        if ($consent) {
            $c->consents()->create(['purpose' => 'marketing', 'channel' => null, 'source' => 'test', 'given_at' => now()]);
        }

        return $c;
    }

    private function social(string $provider, string $name): SocialAccount
    {
        return SocialAccount::query()->create(['agency_id' => $this->agency->id, 'provider' => $provider, 'external_id' => $provider.'-page', 'name' => $name, 'token' => 'tok-'.$provider]);
    }

    private function event(Listing $listing, string $type, array $payload): OutboxEvent
    {
        return (new OutboxEvent)->forceFill(['aggregate_type' => 'listing', 'aggregate_id' => $listing->id, 'event_type' => $type, 'payload' => $payload]);
    }

    public function test_principals_choose_what_each_moment_does(): void
    {
        $this->actingAs($this->principal)->get('/agency/marketing/campaigns')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/marketing/campaigns')
            ->where('moments.0.key', 'just_listed')->where('moments.0.approval', 'agent')
            ->where('moments.4.key', 'sold')->where('moments.4.audience.nearby', true)
            ->where('connected', false));

        $this->actingAs($this->principal)->put('/agency/marketing/campaigns/settings/price_update', ['approval' => 'automatic', 'channels' => ['facebook', 'email'], 'groups' => ['buyers'], 'nearby' => true, 'send_hour' => 9])
            ->assertSessionHasNoErrors();
        $s = app(Campaigns::class)->settings($this->agency, 'price_update');
        $this->assertSame(['approval' => 'automatic', 'channels' => ['facebook', 'email'], 'audience' => ['groups' => ['buyers'], 'nearby' => true], 'send_hour' => 9], $s);

        $this->actingAs($this->principal)->put('/agency/marketing/campaigns/settings/sold', ['approval' => 'agent', 'channels' => ['sms'], 'groups' => [], 'nearby' => false, 'send_hour' => 10])
            ->assertSessionHasErrors('channels');
        $this->actingAs($this->principal)->put('/agency/marketing/campaigns/settings/sold', ['approval' => 'agent', 'channels' => [], 'groups' => [], 'nearby' => false, 'send_hour' => 22])
            ->assertSessionHasErrors('send_hour');
        $this->actingAs($this->sam)->get('/agency/marketing/campaigns')->assertForbidden();
    }

    public function test_a_listing_going_live_makes_a_campaign_for_the_agent_to_approve(): void
    {
        $this->social('facebook', 'Harbour Realty');
        $this->social('instagram', 'harbourrealty');
        $off = $this->social('linkedin', 'Harbour Realty Pty Ltd');
        $off->forceFill(['enabled' => false])->save();
        $listing = $this->listing();
        $consumer = app(CampaignsConsumer::class);

        $event = $this->event($listing, 'listing.status_changed', ['from' => 'draft', 'to' => 'active']);
        $this->assertTrue($consumer->wants($event));
        $consumer->handle($event);
        $consumer->handle($event); // twice: still one campaign

        $campaign = Campaign::query()->sole();
        $this->assertSame('just_listed', $campaign->moment);
        $this->assertSame('waiting', $campaign->status);
        $this->assertStringContainsString('Manly', (string) $campaign->caption);
        $this->assertEqualsCanonicalizing(['facebook', 'instagram', 'email'], $campaign->items()->pluck('channel')->all(), 'turned-off pages are left out');
        Notification::assertSentTo($this->sam, CampaignReady::class);

        // Open homes and price changes are off by default; rentals never make campaigns.
        $consumer->handle($this->event($listing, 'listing.inspections_changed', ['action' => 'created']));
        $consumer->handle($this->event($listing, 'listing.updated', ['fields' => ['price_min']]));
        $this->assertSame(1, Campaign::query()->count());
        $this->assertNull(app(Campaigns::class)->happened($this->listing(['listing_type' => ListingType::Rental, 'street_number' => '14']), 'just_listed'));
    }

    public function test_approved_campaigns_post_and_email_at_the_send_time_and_show_results(): void
    {
        $this->social('facebook', 'Harbour Realty');
        $this->social('instagram', 'harbourrealty');
        $this->social('linkedin', 'Harbour Realty Pty Ltd');
        $listing = $this->listing();
        $bea = $this->contact('Bea Buyer');
        $this->contact('Vic Vendor', 'vendor');
        $this->contact('No Consent', 'buyer', consent: false);
        $this->contact('Other Kind', 'other');
        $campaign = app(Campaigns::class)->happened($listing, 'just_listed');
        $this->assertNotNull($campaign);

        $this->actingAs($this->sam)->get("/agent/campaigns/{$campaign->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->component('campaigns/show')->where('campaign.status', 'waiting')->where('audience', 2)->has('items', 4));

        $this->actingAs($this->sam)->put("/agent/campaigns/{$campaign->id}", ['caption' => 'Just listed in Manly: sunny home near the beach.', 'email_subject' => 'New in Manly', 'email_intro' => 'Have a look.', 'approve' => true])
            ->assertSessionHasNoErrors();
        $campaign->refresh();
        $this->assertSame('scheduled', $campaign->status);
        $this->assertSame($this->sam->id, $campaign->approved_by);

        $this->assertSame(0, app(Campaigns::class)->tick(), 'not due yet');
        Carbon::setTestNow(now()->addMinutes(2));
        $this->artisan('soldly:campaigns:run')->assertSuccessful();

        $campaign->refresh();
        $this->assertSame('sent', $campaign->status);
        $this->assertSame(['sent'], $campaign->items()->distinct()->pluck('status')->all());
        Http::assertSent(fn (ClientRequest $r) => str_ends_with($r->url(), '/facebook-page/photos') && $r['caption'] !== null && str_contains((string) $r['caption'], 'c='.$campaign->token) && str_contains((string) $r['url'], '/campaign-images/'));
        Http::assertSent(fn (ClientRequest $r) => str_ends_with($r->url(), '/instagram-page/media_publish') && $r['creation_id'] === 'container1');
        Http::assertSent(fn (ClientRequest $r) => str_ends_with($r->url(), '/v2/ugcPosts') && $r['author'] === 'urn:li:organization:linkedin-page');
        Mail::assertSent(CampaignEmail::class, 2);

        // The image the platforms fetch.
        $token = (string) $campaign->items()->where('channel', 'facebook')->value('image_token');
        $this->get("/campaign-images/{$token}.jpg")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/campaign-images/'.str_repeat('a', 32).'.jpg')->assertNotFound();

        // Opens and clicks, then a one-click unsubscribe.
        $r = DB::table('campaign_recipients')->where('contact_id', $bea->id)->first();
        $this->assertNotNull($r);
        $this->get("/o/{$r->token}.gif")->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->get("/c/{$r->token}")->assertRedirectContains('c='.$campaign->token);
        $this->post("/campaign-unsubscribe/{$r->token}")->assertOk();
        $this->assertNotNull($bea->refresh()->opted_out_at);
        $this->assertNotNull($bea->consents()->value('withdrawn_at'));
        $this->get("/campaign-unsubscribe/{$r->token}")->assertInertia(fn (AssertableInertia $page) => $page->component('campaigns/unsubscribed')->where('agency', 'Harbour Realty'));

        $results = app(Campaigns::class)->results($campaign);
        $this->assertSame(['emails' => 2, 'opened' => 1, 'email_clicks' => 1, 'unsubscribed' => 1], array_intersect_key($results, array_flip(['emails', 'opened', 'email_clicks', 'unsubscribed'])));

        // Nothing changes once it has gone out.
        $this->actingAs($this->sam)->put("/agent/campaigns/{$campaign->id}", ['caption' => 'Too late'])->assertSessionHasErrors('campaign');
    }

    public function test_a_visit_from_a_campaign_link_and_the_lead_it_brings_are_counted(): void
    {
        $listing = $this->listing();
        $campaign = app(Campaigns::class)->happened($listing, 'just_listed');
        $this->assertNotNull($campaign);

        $this->get(self::SITE.'/?c='.$campaign->token);
        $this->get(self::SITE.'/?c='.$campaign->token);
        $this->assertSame(1, $campaign->refresh()->visits, 'once per visit');
        $this->assertSame($campaign->id, session('campaign_ref'));
        $this->get(self::SITE.'/?c=nothing-like-a-token');
        $this->assertSame(1, $campaign->refresh()->visits);
    }

    public function test_agents_see_only_their_own_listings_campaigns_and_can_cancel(): void
    {
        $campaign = app(Campaigns::class)->happened($this->listing(), 'just_listed');
        $this->assertNotNull($campaign);

        $this->actingAs($this->alex)->get("/agent/campaigns/{$campaign->id}")->assertNotFound();
        $this->actingAs($this->alex)->get('/agent/campaigns')->assertInertia(fn (AssertableInertia $page) => $page->component('campaigns/index')->has('campaigns', 0));
        $this->actingAs($this->sam)->get('/agent/campaigns')->assertInertia(fn (AssertableInertia $page) => $page->has('campaigns', 1));
        $this->actingAs($this->principal)->get("/agency/campaigns/{$campaign->id}")->assertOk();

        $this->actingAs($this->sam)->post("/agent/campaigns/{$campaign->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $campaign->refresh()->status);
        Carbon::setTestNow(now()->addDay());
        $this->assertSame(0, app(Campaigns::class)->tick());
        Mail::assertNothingSent();
    }

    public function test_just_sold_pieces_show_only_the_suburb_without_the_vendors_consent(): void
    {
        $listing = $this->listing(['status' => ListingStatus::Sold]);
        $data = app(MarketingData::class)->for($listing)['listing'];
        $this->assertSame('Sold', $data['price']);
        $this->assertStringNotContainsString('Harbour St', json_encode($data) ?: '');

        $campaign = app(Campaigns::class)->happened($listing, 'sold');
        $this->assertNotNull($campaign);
        $this->assertStringNotContainsString('Harbour St', (string) $campaign->caption);

        $this->actingAs($this->sam)->post("/agent/campaigns/{$campaign->id}/consent", ['consent' => true])->assertSessionHasNoErrors();
        $this->assertTrue($listing->refresh()->just_sold_consent);
        $this->assertStringContainsString('Harbour St', json_encode(app(MarketingData::class)->for($listing)['listing']) ?: '');
    }

    public function test_letterbox_drops_are_paid_then_the_partner_prints_and_proves_delivery(): void
    {
        $partner = LetterboxPartner::query()->create(['name' => 'Northern Beaches Letterbox', 'email' => 'jobs@nbl.test', 'states' => ['NSW'], 'postcard_cents_per_100' => 6500, 'dl_cents_per_100' => 5500, 'minimum' => 500, 'turnaround_days' => 5]);
        $listing = $this->listing();
        $campaign = app(Campaigns::class)->happened($listing, 'just_listed');
        $this->assertNotNull($campaign);

        $this->actingAs($this->sam)->post("/agent/campaigns/{$campaign->id}/letterbox", ['piece' => 'postcard', 'quantity' => 1000, 'area' => 'Every house within 500m'])
            ->assertRedirect('https://checkout.stripe.test/cs_lb');
        $order = LetterboxOrder::query()->sole();
        $this->assertSame(65000 + 6500, $order->price_cents, '10 lots of $65, plus 10%');

        $this->actingAs($this->sam)->get('/agent/campaigns/letterbox/return?session_id=cs_lb')->assertRedirect("/agent/campaigns/{$campaign->id}");
        $this->assertSame('paid', $order->refresh()->status);
        Notification::assertSentOnDemand(LetterboxNotice::class);

        $this->get("/letterbox/{$order->partner_token}")->assertInertia(fn (AssertableInertia $page) => $page->component('campaigns/letterbox-job')->where('order.quantity', 1000)->whereNot('order.file', null));
        $this->post("/letterbox/{$order->partner_token}", ['status' => 'delivered'])->assertSessionHasErrors('photos');
        $this->post("/letterbox/{$order->partner_token}", ['status' => 'delivered', 'photos' => [UploadedFile::fake()->image('drop.jpg')]])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertCount(1, $order->proof ?? []);
        $this->assertSame(1000, app(Campaigns::class)->results($campaign)['letterboxes']);

        // No partner in the state: no order.
        $partner->forceFill(['states' => ['VIC']])->save();
        $this->expectException(ValidationException::class);
        app(LetterboxOrders::class)->quote($listing, 'postcard', 1000);
    }

    public function test_the_soldly_team_manages_letterbox_partners(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->post('/admin/letterbox-partners', ['name' => 'Inner West Drops', 'email' => 'jobs@iwd.test', 'states' => ['NSW', 'ACT'], 'postcard_cents_per_100' => 7000, 'dl_cents_per_100' => 6000, 'minimum' => 500, 'turnaround_days' => 4, 'active' => true])
            ->assertSessionHasNoErrors();
        $p = LetterboxPartner::query()->sole();
        $this->actingAs($admin)->put("/admin/letterbox-partners/{$p->id}", ['name' => 'Inner West Drops', 'email' => 'jobs@iwd.test', 'states' => ['XX'], 'postcard_cents_per_100' => 7000, 'dl_cents_per_100' => 6000, 'minimum' => 500, 'turnaround_days' => 4])
            ->assertSessionHasErrors('states.0');
        $this->actingAs($admin)->get('/admin/letterbox-partners')->assertInertia(fn (AssertableInertia $page) => $page->has('partners', 1));
        $this->actingAs($this->principal)->get('/admin/letterbox-partners')->assertForbidden();
    }

    public function test_social_accounts_connect_with_a_matching_state_only(): void
    {
        $this->actingAs($this->principal)->post('/agency/marketing/social/meta/connect')->assertRedirectContains('dialog/oauth');
        $this->actingAs($this->principal)->get('/agency/marketing/social/meta/callback?state=wrong&code=abc')->assertRedirect('/agency/marketing/social')->assertSessionHas('status', fn (string $s) => str_contains($s, "didn't match"));
        $this->assertSame(0, SocialAccount::query()->count());

        $a = $this->social('facebook', 'Harbour Realty');
        $this->actingAs($this->principal)->put("/agency/marketing/social/{$a->id}", ['enabled' => false])->assertSessionHasNoErrors();
        $this->assertFalse($a->refresh()->enabled);
        $this->actingAs($this->principal)->get('/agency/marketing/social')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agency/marketing/social')->has('accounts', 1));
        $this->actingAs($this->principal)->delete("/agency/marketing/social/{$a->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, SocialAccount::query()->count());
    }

    /** Sprint 46.3: see each post as it will look, leave one out, choose the time. */
    public function test_previews_show_each_post_with_checks_and_posts_can_be_left_out_and_timed(): void
    {
        $this->social('facebook', 'Harbour Realty');
        $ig = $this->social('instagram', 'harbourrealty');
        $listing = $this->listing();
        app(CampaignsConsumer::class)->handle($this->event($listing, 'listing.status_changed', ['from' => 'draft', 'to' => 'active']));
        $campaign = Campaign::query()->sole();
        $long = str_repeat('Sunny rooms and a big garden. ', 10).'#Manly';
        $campaign->forceFill(['captions' => ['facebook' => 'The best home in Manly.', 'instagram' => $long, 'linkedin' => 'A home']])->save();
        $ig->forceFill(['status' => 'expired'])->save();

        $previews = collect($this->actingAs($this->sam)->get("/agent/campaigns/{$campaign->id}")->assertOk()
            ->viewData('page')['props']['previews'])->keyBy('channel');
        $fb = $previews['facebook'];
        $this->assertStringContainsString('?c='.$campaign->token, $fb['text']); // the tagged link goes under the words
        $this->assertFalse(collect($fb['checks'])->firstWhere('key', 'words')['ok']); // "best" is flagged
        $this->assertTrue(collect($fb['checks'])->firstWhere('key', 'image')['ok']);
        $this->assertFalse($fb['ready']);
        $insta = $previews['instagram'];
        $this->assertTrue($insta['more']);
        $this->assertLessThanOrEqual(125, mb_strlen($insta['shown']));
        $this->assertFalse(collect($insta['checks'])->firstWhere('key', 'account')['ok']); // needs connecting again
        $this->assertStringContainsString('1 of 30 hashtags', collect($insta['checks'])->firstWhere('key', 'length')['detail']);

        // Leave Instagram out; the rest still goes. Put it back; leave it out again.
        $item = $campaign->items()->where('channel', 'instagram')->sole();
        $this->post("/agent/campaigns/{$campaign->id}/items/{$item->id}", ['include' => false])->assertSessionHasNoErrors();
        $this->assertSame(['skipped', Campaigns::LEFT_OUT], [$item->fresh()?->status, $item->fresh()?->error]);
        $this->post("/agent/campaigns/{$campaign->id}/items/{$item->id}", ['include' => true]);
        $this->assertSame('pending', $item->fresh()?->status);
        $this->post("/agent/campaigns/{$campaign->id}/items/{$item->id}", ['include' => false]);
        $this->assertTrue(collect($this->get("/agent/campaigns/{$campaign->id}")->viewData('page')['props']['previews'])->firstWhere('channel', 'instagram')['left_out']);

        // Approve with a chosen time (Sydney), then move it; times outside the next 30 days are refused.
        $this->put("/agent/campaigns/{$campaign->id}", ['approve' => true, 'send_at' => '2027-02-11T18:30'])->assertSessionHasNoErrors();
        $campaign->refresh();
        $this->assertSame(['scheduled', '2027-02-11 07:30:00'], [$campaign->status, $campaign->scheduled_at?->utc()->toDateTimeString()]);
        $this->put("/agent/campaigns/{$campaign->id}", ['send_at' => '2027-02-10T09:00'])->assertSessionHasErrors('send_at'); // already past
        $this->put("/agent/campaigns/{$campaign->id}", ['send_at' => '2027-04-01T09:00'])->assertSessionHasErrors('send_at');
        $this->put("/agent/campaigns/{$campaign->id}", ['send_at' => '2027-02-12T09:15'])->assertSessionHasNoErrors();
        $this->assertSame('2027-02-11 22:15:00', $campaign->fresh()?->scheduled_at?->utc()->toDateTimeString());

        // When it goes, the left-out post is not sent.
        Carbon::setTestNow(Carbon::parse('2027-02-11 22:20:00', 'UTC'));
        app(Campaigns::class)->tick();
        $this->assertSame('skipped', $item->fresh()?->status);
        $this->assertSame('sent', $campaign->items()->where('channel', 'facebook')->value('status'));
        $this->post("/agent/campaigns/{$campaign->id}/items/{$item->id}", ['include' => true])->assertSessionHasErrors('campaign');
        // Another agency's item can't be touched through this campaign.
        $this->post("/agent/campaigns/{$campaign->id}/items/999999", ['include' => false])->assertNotFound();
    }

    public function test_the_marketing_pieces_include_a_share_kit_once_live(): void
    {
        $listing = $this->listing();
        $json = $this->actingAs($this->principal)->getJson("/agency/listings/{$listing->public_id}/marketing")->assertOk()->json('share');
        $this->assertIsArray($json);
        $this->assertStringContainsString('Manly', (string) $json['text']);

        $draft = $this->listing(['status' => ListingStatus::Draft, 'street_number' => '16']);
        $this->assertNull($this->actingAs($this->principal)->getJson("/agency/listings/{$draft->public_id}/marketing")->assertOk()->json('share'));
    }
}
