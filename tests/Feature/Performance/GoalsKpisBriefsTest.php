<?php

namespace Tests\Feature\Performance;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ai\NoAiClient;
use App\Domain\Booking\Bookings;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Workspace\ContactWorkspace;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Performance\Jobs\GenerateLeadBrief;
use App\Domain\Performance\Kpis;
use App\Domain\Performance\LeadBriefs;
use App\Domain\Performance\Notifications\WeeklyCoach;
use App\Domain\Performance\WeeklyCoaching;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 33.7: goals and KPIs counted automatically, AI lead briefs, and the Monday coach. */
class GoalsKpisBriefsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $sam;

    private User $jo;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test', 'mail.from.address' => 'hello@soldly.test', 'inbox.inbound_domain' => 'in.soldly.test']);
        Notification::fake();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->app->instance(AiClient::class, new NoAiClient);
        Carbon::setTestNow(Carbon::parse('2027-04-15 10:00', 'Australia/Sydney')); // half way through April
        $this->agency = Agency::factory()->create(['name' => 'Real Estate Geelong', 'licence_state' => 'VIC']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Real Estate Geelong', 'slug' => 'geelong']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Jess Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $this->jo = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Jo Agent']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function contact(string $name, string $email, string $kind = 'buyer'): Contact
    {
        return Contact::query()->create(['agency_id' => $this->agency->id, 'name' => $name, 'email' => $email, 'kind' => $kind, 'source' => 'manual', 'agent_id' => $this->sam->id]);
    }

    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => null, 'status' => ListingStatus::Active, 'lead_agent_id' => $this->sam->id,
            'street_number' => '12', 'street_name' => 'Bay St', 'suburb_name' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', ...$attributes]);
    }

    public function test_goals_are_set_and_results_counted_from_what_the_agent_did(): void
    {
        $this->actingAs($this->sam)->put('/agent/goals', ['period' => '2027-04', 'calls' => 40, 'appraisals' => 6, 'listings' => 2, 'sales' => 2, 'commission' => 30000])->assertSessionHas('status');
        $this->actingAs($this->jo)->put("/agency/goals/{$this->sam->id}", ['period' => '2027-04', 'calls' => 1, 'appraisals' => 1, 'listings' => 1, 'sales' => 1, 'commission' => 1])->assertForbidden();

        $bea = $this->contact('Bea Buyer', 'bea@x.test');
        foreach (range(1, 21) as $i) {
            app(ContactWorkspace::class)->log($bea, $this->sam, 'call', 'answered', null);
        }
        app(ContactWorkspace::class)->log($bea, $this->jo, 'call', 'answered', null); // Jo's call isn't Sam's
        $listed = $this->listing(['listed_at' => now()->subDays(3)]);
        $sold = $this->listing(['status' => ListingStatus::Sold, 'listed_at' => now()->subMonths(2), 'sold_at' => now()->subDays(2), 'street_number' => '3']);
        $deal = new PipelineDeal(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'contact_id' => $bea->id, 'name' => 'Bea', 'address' => '3 Bay St', 'source' => 'appraisal_request',
            'stage' => 'sold', 'listing_id' => $sold->id, 'expected_price' => 800000, 'commission_percent' => 2]);
        $deal->save();
        $deal2 = new PipelineDeal(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Vic', 'address' => '9 Hill Rd', 'source' => 'portal', 'stage' => 'listed', 'listing_id' => $listed->id]);
        $deal2->save();
        (new PipelineDeal(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Ola', 'address' => '1 Sea Rd', 'source' => 'portal', 'stage' => 'new']))->save();
        DB::table('appraisals')->insert(['pipeline_deal_id' => $deal2->id, 'agent_id' => $this->sam->id, 'starts_at' => now()->subDays(5), 'minutes' => 45, 'location' => '9 Hill Rd', 'completed_at' => now()->subDays(5), 'created_at' => now(), 'updated_at' => now()]);
        $conversation = Conversation::query()->create(['agency_id' => $this->agency->id, 'contact_id' => $bea->id, 'assigned_to' => $this->sam->id, 'subject' => 'x', 'status' => 'open',
            'reply_token' => str_repeat('r', 24), 'last_message_at' => now()]);
        DB::table('conversations')->where('id', $conversation->id)->update(['created_at' => now()->subMinutes(30), 'first_replied_at' => now()->subMinutes(22)]);

        $card = app(Kpis::class)->scorecard($this->agency->id, $this->sam);
        $rows = collect($card['rows'])->keyBy('key');
        $this->assertSame([21, 40, true], [$rows['calls']['actual'], $rows['calls']['goal'], $rows['calls']['on_track']]); // 21 of 40 half way through: on track
        $this->assertSame([1, false], [$rows['appraisals']['actual'], $rows['appraisals']['on_track']]); // 1 of 6: behind
        $this->assertSame([1, 1, 1600000], [$rows['listings']['actual'], $rows['sales']['actual'], $rows['commission_cents']['actual']]);
        $this->assertSame([3, 2, 2, 1], array_column($card['funnel'], 'count'));
        $this->assertSame(['median_minutes' => 8, 'within_15' => 100, 'answered' => 1], $card['reply']);
        $this->assertEqualsCanonicalizing([['source' => 'Appraisal request', 'listings' => 1], ['source' => 'Portal enquiry', 'listings' => 1]], $card['sources']);

        $this->actingAs($this->sam)->get('/agent/scorecard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('kpis.rows.0.actual', 21)->where('kpis.month', 'April 2027'));
        $this->actingAs($this->sam)->get('/agency/goals')->assertForbidden();
        $this->actingAs($this->principal)->put("/agency/goals/{$this->jo->id}", ['period' => '2027-04', 'calls' => 30, 'appraisals' => 2, 'listings' => 1, 'sales' => 1, 'commission' => 10000])->assertSessionHas('status');
        $this->actingAs($this->principal)->get('/agency/goals')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/goals')->has('team', 3)->where('team.1.name', 'Jo Agent')->where('team.1.rows.0.goal', 30));
    }

    public function test_a_new_enquiry_gets_a_lead_brief_with_a_draft_reply_in_the_inbox(): void
    {
        $listing = $this->listing(['listed_at' => now()]);
        $this->app->instance(AiClient::class, new FakeAiClient([(string) json_encode([
            'who' => 'Bea Buyer, new to you, enquired through your website.', 'looked_at' => '12 Bay St, Geelong.', 'asked' => 'Whether she can sell her unit first.',
            'also_selling' => 'Yes: she owns a unit she needs to sell.', 'next_step' => 'Call today and offer an appraisal of her unit.', 'draft' => "Hi Bea,\n\nHappy to help with both.\n\nSam",
        ])]));
        Queue::fake([GenerateLeadBrief::class]);
        app(ListingEnquiries::class)->receive($listing, ['name' => 'Bea Buyer', 'email' => 'bea@x.test', 'phone' => '0412 345 678', 'message' => 'Love it, but I need to sell my unit first.'], EnquirySource::Storefront);
        $this->artisan('soldly:outbox:dispatch')->assertSuccessful();
        $conversation = Conversation::query()->sole();
        $job = null;
        Queue::assertPushed(GenerateLeadBrief::class, function (GenerateLeadBrief $j) use ($conversation, &$job) {
            $job = $j;

            return $j->type === 'conversation' && $j->id === $conversation->id && $j->delay !== null; // a minute later, once the message is stored
        });
        $this->assertInstanceOf(GenerateLeadBrief::class, $job);
        $job->handle(app(LeadBriefs::class));

        $brief = app(LeadBriefs::class)->present('conversation', $conversation->id);
        $this->assertNotNull($brief, 'a brief is written when the lead is assigned');
        $this->assertSame('Yes: she owns a unit she needs to sell.', $brief['also_selling']);
        /** @var FakeAiClient $ai */
        $ai = app(AiClient::class);
        $asked = (string) $ai->calls[0]['content'][0]['text'];
        $this->assertStringContainsString('Love it, but I need to sell my unit first.', $asked);
        $this->assertStringContainsString($listing->displayAddress(), $asked);
        $this->actingAs($this->sam)->get("/agent/inbox/{$conversation->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('current.brief.draft', "Hi Bea,\n\nHappy to help with both.\n\nSam"));
        $this->actingAs($this->sam)->get("/agent/contacts/{$conversation->contact_id}")->assertInertia(fn (AssertableInertia $page) => $page->where('brief.next_step', 'Call today and offer an appraisal of her unit.'));
    }

    public function test_bookings_get_a_brief_even_without_ai(): void
    {
        AgentSite::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'slug' => 'sam-agent', 'published' => true]);
        $booking = app(Bookings::class)->book($this->sam, $this->agency->id, 'appraisal', Carbon::parse('2027-04-16 14:00', 'Australia/Sydney'),
            ['name' => 'Vic Vendor', 'email' => 'vic@x.test', 'mobile' => '0412 999 888', 'address' => '9 Hill Rd, Geelong', 'notes' => 'Thinking of selling in spring']);
        $brief = app(LeadBriefs::class)->present('booking', $booking->id);
        $this->assertNotNull($brief);
        $this->assertSame('Maybe: they mentioned selling or asked about an appraisal.', $brief['also_selling']);
        $this->assertSame('Confirm the appraisal and prepare for it.', $brief['next_step']);
        $this->assertStringStartsWith('Hi Vic,', $brief['draft']);
        $this->assertStringEndsWith('Sam', $brief['draft']);
        $this->actingAs($this->sam)->get('/agent/bookings')->assertInertia(fn (AssertableInertia $page) => $page->where('upcoming.0.brief.asked', '“Thinking of selling in spring”'));
    }

    public function test_the_monday_coach_says_what_went_well_what_slipped_and_who_to_call(): void
    {
        app(Kpis::class)->setGoals($this->agency->id, $this->sam, '2027-04', ['calls' => 100, 'appraisals' => 0, 'listings' => 0, 'sales' => 0, 'commission_cents' => 0], $this->sam);
        $bea = $this->contact('Bea Buyer', 'bea@x.test');
        Carbon::setTestNow(Carbon::parse('2027-04-08 10:00', 'Australia/Sydney')); // last week
        app(ContactWorkspace::class)->log($bea, $this->sam, 'call', 'answered', null);
        app(ContactWorkspace::class)->log($bea, $this->sam, 'call', 'left_message', null);
        DB::table('tasks')->insert(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'created_by' => $this->sam->id, 'title' => 'Call about the contract', 'about_type' => 'contact',
            'about_id' => $bea->id, 'due_at' => Carbon::parse('2027-04-12 08:00', 'Australia/Sydney')->utc(), 'repeat' => 'none', 'source' => 'agent', 'created_at' => now(), 'updated_at' => now()]);
        Carbon::setTestNow(Carbon::parse('2027-04-12 07:41', 'Australia/Sydney')); // Monday

        $this->assertSame(1, app(WeeklyCoaching::class)->send()); // Jo and Jess have nothing yet
        Notification::assertSentTo($this->sam, WeeklyCoach::class, function (WeeklyCoach $n) {
            $lines = $n->toMail($this->sam)->introLines;

            return $lines[0] === 'Last week went well: 2 calls.' && $lines[1] === 'Behind for the month: calls 2 of 100.' && str_starts_with((string) $lines[2], '1. Bea Buyer: You planned this');
        });
    }
}
