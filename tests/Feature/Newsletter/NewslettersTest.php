<?php

namespace Tests\Feature\Newsletter;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\NoAiClient;
use App\Domain\Campaigns\Mail\CampaignEmail;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Models\ContactConsent;
use App\Domain\Contact\Workspace\CallList;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Newsletter\Engagement;
use App\Domain\Newsletter\MarketUpdates;
use App\Domain\Newsletter\Newsletter;
use App\Domain\Newsletter\Newsletters;
use App\Domain\Newsletter\Notifications\HotContactNotice;
use App\Domain\Plans\FollowUpPlans;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\Models\SuburbMedian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 33.5: newsletters, the monthly market update and the engagement score. */
class NewslettersTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'http://geelong.stores.soldly.test';

    private Agency $agency;

    private User $principal;

    private User $sam;

    private User $jo;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test', 'mail.from.address' => 'hello@soldly.test']);
        Mail::fake();
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->app->instance(AiClient::class, new NoAiClient);
        Carbon::setTestNow(Carbon::parse('2027-04-05 09:00', 'Australia/Sydney'));
        $this->agency = Agency::factory()->create(['name' => 'Real Estate Geelong', 'licence_state' => 'VIC']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Real Estate Geelong', 'slug' => 'geelong']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Jess Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent', 'email' => 'sam@geelong.test']);
        $this->jo = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Jo Agent']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function contact(string $name, string $email, ?User $agent, bool $consent = true, string $kind = 'buyer'): Contact
    {
        $contact = Contact::query()->create(['agency_id' => $this->agency->id, 'name' => $name, 'email' => $email, 'kind' => $kind, 'source' => 'manual', 'agent_id' => $agent?->id]);
        if ($consent) {
            ContactConsent::query()->create(['contact_id' => $contact->id, 'purpose' => 'marketing', 'channel' => null, 'source' => 'manual', 'given_at' => now()]);
        }

        return $contact;
    }

    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => null, 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(10), 'lead_agent_id' => $this->sam->id,
            'street_number' => '12', 'street_name' => 'Bay St', 'suburb_name' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', ...$attributes]);
    }

    public function test_an_agent_sends_a_newsletter_only_to_their_own_people_who_agreed(): void
    {
        $bea = $this->contact('Bea Buyer', 'bea@x.test', $this->sam);
        $this->contact('Nora Noconsent', 'nora@x.test', $this->sam, false);
        $this->contact('Jo’s Buyer', 'other@x.test', $this->jo);
        $listing = $this->listing();

        $this->actingAs($this->sam)->post('/agent/newsletters', ['template' => 'new_listings'])->assertRedirect();
        $newsletter = Newsletter::query()->sole();
        $this->assertSame($this->sam->id, $newsletter->user_id);
        $this->actingAs($this->sam)->get("/agent/newsletters/{$newsletter->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agent/newsletter')->where('audience_count', 1)->where('listings.0.id', $listing->id)->where('can_manage', false));
        $this->actingAs($this->jo)->get("/agent/newsletters/{$newsletter->id}")->assertNotFound();

        $this->actingAs($this->sam)->put("/agent/newsletters/{$newsletter->id}", ['subject' => 'New homes for {first_name}', 'blocks' => [
            ['type' => 'text', 'text' => 'Hi {first_name}, have a look.'], ['type' => 'listings', 'title' => 'Just listed', 'ids' => [$listing->id, 999999]],
            ['type' => 'button', 'label' => 'Book a chat', 'url' => 'https://example.com/book'],
        ], 'audience' => ['groups' => ['buyer', 'vendor', 'other'], 'tag' => null, 'everyone' => true]])->assertSessionHasNoErrors();
        $newsletter->refresh();
        $this->assertSame([$listing->id], $newsletter->blocks[1]['ids']); // only the agency's own listings
        $this->assertFalse($newsletter->audience['everyone']); // agents send to their own people
        $this->actingAs($this->sam)->put("/agent/newsletters/{$newsletter->id}", ['subject' => 'x', 'blocks' => [['type' => 'button', 'label' => 'Go', 'url' => 'javascript:alert(1)']], 'audience' => ['groups' => ['buyer']]])
            ->assertSessionHasErrors('blocks.0');

        $this->actingAs($this->sam)->post("/agent/newsletters/{$newsletter->id}/send")->assertSessionHas('status');
        Mail::assertSent(CampaignEmail::class, 1);
        Mail::assertSent(CampaignEmail::class, function (CampaignEmail $mail) use ($bea) {
            $envelope = $mail->envelope();

            return $mail->hasTo('bea@x.test') && $mail->title === 'New homes for Bea' && $envelope->from?->name === 'Sam Agent at Real Estate Geelong'
                && ($envelope->replyTo[0]->address ?? null) === 'sam@geelong.test'
                && str_contains($mail->body, '/n/'.DB::table('newsletter_recipients')->where('contact_id', $bea->id)->value('token').'.gif')
                && str_contains($mail->body, '/c?signature=') === false && str_contains($mail->body, 'signature=')
                && str_contains($mail->body, 'Hi Bea, have a look.');
        });
        $this->assertSame('sent', $newsletter->refresh()->status);
        $this->actingAs($this->sam)->post("/agent/newsletters/{$newsletter->id}/send")->assertSessionHasErrors('send'); // never twice
        $this->actingAs($this->sam)->get('/agent/newsletters')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agent/newsletters')->where('newsletters.0.report.sent', 1)->has('templates', 5));
    }

    public function test_opens_clicks_and_homes_viewed_build_the_score_and_unsubscribe_stops_everything(): void
    {
        $bea = $this->contact('Bea Buyer', 'bea@x.test', $this->sam);
        $listing = $this->listing();
        $newsletter = Newsletter::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'kind' => 'one_off', 'subject' => 'Hi', 'status' => 'scheduled', 'scheduled_at' => now(),
            'blocks' => [['type' => 'listings', 'title' => '', 'ids' => [$listing->id]]], 'audience' => ['groups' => ['buyer'], 'tag' => null, 'everyone' => false]]);
        app(Newsletters::class)->deliver($newsletter);
        $token = (string) DB::table('newsletter_recipients')->value('token');

        $this->get("/n/{$token}.gif")->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->get("/n/{$token}.gif"); // counted once
        $this->assertSame(1, $bea->refresh()->engagement_score);

        $path = app(PublicListings::class)->path($listing);
        $target = Storefront::query()->sole()->url($path);
        $this->get('/n/'.$token.'/c?u='.urlencode($target))->assertForbidden(); // links are signed
        $this->get(URL::signedRoute('newsletters.click', ['token' => $token, 'u' => $target]))->assertRedirect($target.'?k='.$token);
        $this->assertSame(4, $bea->refresh()->engagement_score);

        // Landing on the agency's site with the key: the visit and the home are counted, and a cookie remembers them.
        $this->get(self::SITE.$path.'?k='.$token)->assertCookie(Engagement::COOKIE);
        $this->assertEqualsCanonicalizing(['open', 'click', 'site_visit', 'listing_view'], DB::table('contact_engagements')->pluck('kind')->all());
        $this->assertSame(7, $bea->refresh()->engagement_score);
        $this->get(self::SITE.$path.'?k='.$token); // once a day each
        $this->assertSame(7, $bea->refresh()->engagement_score);

        $this->post("/n/{$token}/unsubscribe")->assertOk(); // mail apps' one-click, no CSRF token
        $this->assertNotNull($bea->refresh()->opted_out_at);
        $this->assertNotNull(DB::table('newsletter_recipients')->value('unsubscribed_at'));
        $this->get("/n/{$token}/unsubscribe")->assertInertia(fn (AssertableInertia $page) => $page->component('campaigns/unsubscribed')->where('agency', 'Real Estate Geelong'));
        $this->get(self::SITE.$path.'?k='.$token); // unsubscribed people are no longer tracked
        $this->assertSame(4, DB::table('contact_engagements')->count());
    }

    public function test_hot_contacts_alert_their_agent_once_and_top_who_to_call(): void
    {
        $bea = $this->contact('Bea Buyer', 'bea@x.test', $this->sam);
        $engagement = app(Engagement::class);
        foreach (range(1, 4) as $i) {
            $engagement->record($bea->refresh(), 'click');
        }
        $this->assertSame(12, $bea->refresh()->engagement_score);
        Notification::assertSentTo($this->sam, HotContactNotice::class, fn (HotContactNotice $n) => $n->toMail($this->sam)->subject === 'Bea Buyer is showing interest'
            && str_contains((string) $n->toMail($this->sam)->introLines[0], 'clicked 4 links'));
        $engagement->record($bea->refresh(), 'open');
        Notification::assertSentToTimes($this->sam, HotContactNotice::class, 1);

        $list = app(CallList::class)->for($this->sam, $this->agency);
        $this->assertTrue(collect($list)->contains(fn ($row) => $row['contact']['id'] === $bea->id && collect($row['reasons'])->contains(fn ($r) => str_starts_with($r, 'Showing interest: opened an email, clicked 4 links'))));

        // Scores fall as activity leaves the 30-day window.
        Carbon::setTestNow(now()->addDays(31));
        $this->assertSame(1, $engagement->decay());
        $this->assertSame(0, $bea->refresh()->engagement_score);
    }

    public function test_the_monthly_market_update_waits_for_approval_then_goes_from_each_agent(): void
    {
        $this->contact('Bea Buyer', 'bea@x.test', $this->sam);
        $this->contact('Vic Vendor', 'vic@x.test', $this->sam, true, 'vendor');
        $suburb = Suburb::query()->create(['name' => 'Geelong', 'postcode' => '3220', 'state' => 'VIC', 'slug' => 'geelong-vic-3220']);
        SuburbMedian::query()->create(['suburb_id' => $suburb->id, 'property_type' => 'house', 'median_price' => 812000, 'sales_count' => 41, 'period_end' => '2027-03-31', 'source' => 'test']);
        $new = $this->listing(['suburb_id' => $suburb->id, 'listed_at' => Carbon::parse('2027-03-10')]);
        $sold = $this->listing(['suburb_id' => $suburb->id, 'status' => ListingStatus::Sold, 'listed_at' => Carbon::parse('2027-01-10'), 'sold_at' => Carbon::parse('2027-03-20'), 'street_number' => '3']);

        $this->assertSame(0, app(MarketUpdates::class)->monthly()); // not approved yet
        $this->actingAs($this->sam)->put('/agent/market-update', ['market_update' => true, 'day_of_month' => 5, 'intro' => 'Hi', 'sections' => [], 'approve' => true])->assertForbidden();
        $this->actingAs($this->principal)->get('/agency/newsletters')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/newsletters')->where('market.approved', false)->where('can_manage', true)->where('market.preview', fn (string $html) => str_contains($html, 'This month')));
        $this->actingAs($this->principal)->put('/agency/market-update', ['market_update' => true, 'day_of_month' => 5, 'intro' => "Hi {first_name},\n\nYour monthly update.",
            'sections' => ['listed' => true, 'sold' => true, 'market' => true, 'article' => true], 'approve' => true])->assertSessionHas('status');

        $this->assertSame(1, app(MarketUpdates::class)->monthly()); // Sam has people to send to; Jo and Jess don't
        $update = Newsletter::query()->where('kind', 'market_update')->where('user_id', $this->sam->id)->sole();
        $this->assertSame(['2027-03', 'sent', 'Your March property update'], [$update->period, $update->status, $update->subject]);
        $types = array_column($update->blocks, 'type');
        $this->assertSame(['text', 'listings', 'listings', 'market', 'article', 'button'], $types);
        $this->assertSame([$new->id], $update->blocks[1]['ids']);
        $this->assertSame([$sold->id], $update->blocks[2]['ids']);
        $this->assertSame('$812,000', $update->blocks[3]['rows'][0]['median']);
        Mail::assertSent(CampaignEmail::class, 2);
        Mail::assertSent(CampaignEmail::class, fn (CampaignEmail $m) => $m->hasTo('vic@x.test') && str_contains($m->body, 'Hi Vic,') && str_contains($m->body, '$812,000'));

        $this->assertSame(0, app(MarketUpdates::class)->monthly()); // once a month
        $this->assertSame(2, Newsletter::query()->where('status', 'cancelled')->count()); // Jo and Jess had nobody to send to

        // Changing the wording without approving sends it back for approval.
        $this->actingAs($this->principal)->put('/agency/market-update', ['market_update' => true, 'day_of_month' => 5, 'intro' => 'Different words', 'sections' => ['listed' => true], 'approve' => false]);
        $this->assertNull(app(MarketUpdates::class)->settings($this->agency)->approved_at);
    }

    public function test_one_click_unsubscribe_from_a_plan_email_works_from_mail_apps(): void
    {
        $plans = app(FollowUpPlans::class);
        $plan = $plans->save($this->agency, $this->principal, ['name' => 'Check in', 'trigger' => 'manual', 'steps' => [['type' => 'wait', 'days' => 2], ['type' => 'email', 'subject' => 'Hi', 'body' => 'Hi']]]);
        $enrolment = $plans->enrol($plan, $this->contact('Bea Buyer', 'bea@x.test', $this->sam), $this->sam->id);
        $this->assertNotNull($enrolment);

        $this->post(URL::signedRoute('plans.unsubscribe', ['enrolment' => $enrolment->id]))->assertOk(); // no CSRF token, as mail apps send it
        $this->assertSame('stopped', $enrolment->refresh()->status);
    }
}
