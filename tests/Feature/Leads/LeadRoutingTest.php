<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Leads\LeadRouter;
use App\Domain\Leads\Models\AgentSetting;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Leads\Models\LeadRoutingRule;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Notifications\LeadAssigned;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Notifications\ListingEnquiryReceived;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Shared\Consent\Consent;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Domain\Valuation\Models\SuburbMedian;
use App\Models\User;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class LeadRoutingTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $sam;

    private User $tia;

    private Suburb $seaview;

    private Suburb $hillcrest;

    protected function setUp(): void
    {
        parent::setUp();
        // Monday 1 March 2027, 10am in Melbourne.
        Carbon::setTestNow(Carbon::parse('2027-03-01 10:00', 'Australia/Melbourne'));
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test',
            'valuation.estimators' => ['suburb_median'], 'valuation.address.driver' => 'suburbs']);
        Notification::fake();
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active, 'licence_state' => 'VIC']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $this->tia = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Tia Agent']);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC']);
        $this->hillcrest = Suburb::factory()->create(['name' => 'Hillcrest', 'postcode' => '3998', 'state' => 'VIC']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function listing(?int $leadAgent): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => null, 'lead_agent_id' => $leadAgent, 'state' => 'VIC', 'suburb_id' => $this->seaview->id,
            'suburb_name' => 'Seaview', 'postcode' => '3999', 'status' => ListingStatus::Active, 'listed_at' => now()]);
    }

    private function enquire(Listing $listing, string $email): Conversation
    {
        app(ListingEnquiries::class)->receive($listing, ['name' => 'Bea Buyer', 'email' => $email, 'phone' => '0412 '.random_int(100, 999).' '.random_int(100, 999), 'message' => 'Is it still for sale?'], EnquirySource::RealEstateComAu);

        return Conversation::query()->latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $suburbs
     */
    private function settings(User $user, array $attributes, array $suburbs = []): AgentSetting
    {
        $s = AgentSetting::query()->updateOrCreate(['agency_id' => $this->agency->id, 'user_id' => $user->id], $attributes);
        $s->suburbs()->sync($suburbs);

        return $s;
    }

    public function test_enquiries_go_to_the_listing_agent_or_their_cover_and_record_why(): void
    {
        $listing = $this->listing($this->sam->id);
        $conversation = $this->enquire($listing, 'bea@buyer.test');
        $this->assertSame($this->sam->id, $conversation->assigned_to);
        $a = LeadAssignment::query()->sole();
        $this->assertSame('Listing agent', $a->rule);
        $this->assertSame('portal', $a->source);
        $this->assertSame('2027-03-01 10:15', $a->due_at->setTimezone('Australia/Melbourne')->format('Y-m-d H:i'));
        // One email: the enquiry itself, which says why and by when (Sprint 23.2).
        Notification::assertSentTo($this->sam, ListingEnquiryReceived::class);
        Notification::assertNotSentTo($this->sam, LeadAssigned::class);

        $this->settings($this->sam, ['working' => false, 'away_until' => now()->addDays(5), 'cover_user_id' => $this->tia->id]);
        $second = $this->enquire($listing, 'cal@buyer.test');
        $this->assertSame($this->tia->id, $second->assigned_to);
        $this->assertStringContainsString('Sam Agent is the listing agent and is away, so Tia Agent is covering', LeadAssignment::query()->latest('id')->firstOrFail()->reason);
    }

    public function test_rules_territories_and_turns_decide_seller_leads_and_the_tester_explains_it(): void
    {
        $this->settings($this->tia, ['working' => true], [$this->hillcrest->id]);
        LeadRoutingRule::query()->create(['agency_id' => $this->agency->id, 'priority' => 10, 'name' => 'Seaview appraisals', 'sources' => ['appraisal_request'],
            'suburb_ids' => [$this->seaview->id], 'user_ids' => [$this->sam->id, $this->principal->id], 'active' => true]);

        $this->actingAs($this->principal)->postJson('/agency/team/routing/test', ['source' => 'appraisal_request', 'suburb_id' => $this->seaview->id])
            ->assertOk()->assertJsonPath('rule', 'Seaview appraisals');
        $this->postJson('/agency/team/routing/test', ['source' => 'appraisal_request', 'suburb_id' => $this->hillcrest->id])
            ->assertJsonPath('agent', 'Tia Agent')->assertJsonPath('reason', 'Hillcrest is in Tia Agent\'s territory');

        // Two Seaview appraisal requests take turns between the rule's two people.
        $deal = fn () => PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'name' => 'Owner', 'address' => '1 Beach Rd', 'suburb_id' => $this->seaview->id, 'source' => 'appraisal_request']);
        $router = app(LeadRouter::class);
        $first = $router->deal($deal());
        $this->travel(1)->minutes();
        $second = $router->deal($deal());
        $this->assertNotSame($first?->user_id, $second?->user_id);

        // A cap of one unanswered lead skips a full agent.
        $this->settings($this->sam, ['working' => true, 'lead_cap' => 1]);
        LeadRoutingRule::query()->delete();
        $this->settings($this->principal, ['working' => false]);
        $other = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'name' => 'Owner', 'address' => '2 Hill St', 'source' => 'manual']);
        LeadAssignment::query()->where('user_id', $this->sam->id)->update(['first_reply_at' => null]);
        $this->assertSame($this->tia->id, $router->deal($other)?->user_id);
    }

    public function test_an_unanswered_lead_moves_on_and_the_principal_is_told_but_a_reply_stops_the_clock(): void
    {
        $listing = $this->listing($this->sam->id);
        $conversation = $this->enquire($listing, 'bea@buyer.test');
        $answered = $this->enquire($this->listing($this->sam->id), 'dan@buyer.test');
        app(Inbox::class)->reply($answered, $this->sam, 'Yes it is! Come Saturday.', 'email');

        $this->travel(16)->minutes();
        $this->artisan('soldly:leads:run')->assertSuccessful();
        $this->assertNotSame($this->sam->id, $conversation->refresh()->assigned_to);
        $moved = LeadAssignment::query()->where('lead_id', $conversation->id)->where('user_id', $this->sam->id)->firstOrFail();
        $this->assertNotNull($moved->moved_at);
        $this->assertSame($conversation->assigned_to, $moved->moved_to);
        Notification::assertSentTo($this->principal, LeadAssigned::class);
        $this->assertSame($this->sam->id, $answered->refresh()->assigned_to);
        $this->assertNotNull(LeadAssignment::query()->where('lead_id', $answered->id)->firstOrFail()->first_reply_at);
    }

    public function test_after_hours_the_reply_time_starts_the_next_business_morning(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-05 19:00', 'Australia/Melbourne')); // Friday evening
        $this->enquire($this->listing($this->sam->id), 'bea@buyer.test');
        $this->assertSame('2027-03-08 08:15', LeadAssignment::query()->sole()->due_at->setTimezone('Australia/Melbourne')->format('Y-m-d H:i'));
    }

    public function test_an_appraisal_request_on_the_agencys_storefront_becomes_a_routed_seller_lead(): void
    {
        $this->seed(StorefrontSeeder::class);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Private Sale', 'slug' => 'harbour']);
        SuburbMedian::query()->create(['suburb_id' => $this->seaview->id, 'property_type' => 'house', 'median_price' => 1_000_000, 'period_end' => now()->subMonth()->toDateString(), 'source' => 'Test']);
        $this->settings($this->tia, ['working' => true], [$this->seaview->id]);

        $this->post('http://harbour.stores.soldly.test/estimate', ['address_ref' => 'suburb:'.$this->seaview->id, 'property_type' => 'house']);
        $estimate = PriceEstimate::query()->sole();
        $this->get('http://harbour.stores.soldly.test/estimate/'.$estimate->public_id)->assertInertia(fn (AssertableInertia $p) => $p->where('appraisalAgency', 'Harbour Realty'));
        $this->post('http://harbour.stores.soldly.test/estimate/'.$estimate->public_id.'/appraisal', ['name' => 'Olive Owner', 'email' => 'olive@owner.test'])->assertSessionHasErrors('consent');
        $this->post('http://harbour.stores.soldly.test/estimate/'.$estimate->public_id.'/appraisal', ['name' => 'Olive Owner', 'email' => 'Olive@Owner.test', 'phone' => '0412 111 222', 'consent' => '1'])
            ->assertSessionHas('status', 'appraisal-requested');

        $deal = PipelineDeal::query()->sole();
        $this->assertSame('appraisal_request', $deal->source);
        $this->assertSame($this->tia->id, $deal->agent_id);
        $this->assertSame('olive@owner.test', $deal->email);
        $this->assertTrue(Consent::query()->where('purpose', 'appraisal_request')->exists());

        // The agent sees it and says they've been in touch; another agent can't see it.
        $this->actingAs($this->sam)->get('/agent/pipeline/'.$deal->id)->assertNotFound();
        $this->actingAs($this->tia)->get('/agent/pipeline/'.$deal->id)->assertInertia(fn (AssertableInertia $p) => $p->component('pipeline/deal')->where('deal.name', 'Olive Owner'));
        $this->post('/agent/pipeline/'.$deal->id.'/contacted')->assertSessionHas('status');
        $this->assertNotNull(LeadAssignment::query()->sole()->first_reply_at);

        // The SoldSolo storefront has no appraisal form.
        $this->post('http://homes.soldly.test/estimate', ['address_ref' => 'suburb:'.$this->seaview->id, 'property_type' => 'house']);
        $house = PriceEstimate::query()->latest('id')->firstOrFail();
        $this->post('http://homes.soldly.test/estimate/'.$house->public_id.'/appraisal', ['name' => 'X', 'email' => 'x@y.test', 'consent' => '1'])->assertNotFound();
    }

    public function test_principals_set_up_agents_and_rules_and_agents_set_their_own_availability(): void
    {
        $this->actingAs($this->principal)->put('/agency/team/routing/agents/'.$this->sam->id, ['suburb_ids' => [$this->seaview->id], 'property_types' => ['house'], 'working' => true, 'lead_cap' => 5])
            ->assertSessionHas('status');
        $this->put('/agency/team/routing/rules', ['rules' => [['name' => 'Big homes', 'min_price' => 2000000, 'user_ids' => []]]])->assertSessionHasErrors('rules.0.user_ids');
        $this->put('/agency/team/routing/rules', ['rules' => [['name' => 'Big homes', 'min_price' => 2000000, 'user_ids' => [$this->principal->id], 'active' => true]]])->assertSessionHas('status');
        $this->get('/agency/team/routing')->assertInertia(fn (AssertableInertia $p) => $p->component('areas/agency/routing')->has('agents', 3)->where('rules.0.name', 'Big homes')->where('can_edit', true));

        $this->actingAs($this->sam)->put('/agency/team/routing/rules', ['rules' => []])->assertForbidden();
        $this->post('/agent/availability', ['working' => false, 'away_until' => now()->addDays(3)->toDateString(), 'cover_user_id' => $this->tia->id])->assertSessionHas('status');
        $this->assertFalse(AgentSetting::query()->where('user_id', $this->sam->id)->firstOrFail()->available());
        $this->get('/agent')->assertInertia(fn (AssertableInertia $p) => $p->where('availability.working', false)->where('availability.cover_user_id', $this->tia->id));
    }
}
