<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Models\Contact;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Models\Listing;
use App\Http\Controllers\Leads\NewLeadsController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 50.4: every new lead in one queue, most urgent first. */
class NewLeadsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $jess;

    private User $sam;

    private User $aisha;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->agency = Agency::factory()->create();
        $this->jess = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Jess']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam']);
        $this->aisha = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Aisha']);
    }

    private function conversation(User $agent, ?Listing $listing, string $name): Conversation
    {
        $contact = Contact::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'name' => $name, 'email' => Str::slug($name).'@x.test', 'mobile' => '0412 555 000', 'kind' => 'buyer', 'source' => 'storefront']);

        return Conversation::query()->create(['agency_id' => $this->agency->id, 'listing_id' => $listing?->id, 'contact_id' => $contact->id, 'assigned_to' => $agent->id, 'status' => 'open',
            'last_channel' => 'web', 'subject' => 'Website message', 'reply_token' => Str::random(20), 'waiting_since' => now()->subMinutes(20), 'last_message_at' => now()]);
    }

    public function test_agents_see_their_own_new_leads_with_the_overdue_ones_first(): void
    {
        $fresh = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Kim Park', 'address' => '12 Wren St', 'source' => 'appraisal_request', 'stage' => 'new']);
        $late = $this->conversation($this->sam, Listing::factory()->create(['agency_id' => $this->agency->id]), 'Chloe Martin');
        LeadAssignment::query()->forceCreate(['agency_id' => $this->agency->id, 'lead_type' => 'conversation', 'lead_id' => $late->id, 'source' => 'storefront', 'user_id' => $this->sam->id,
            'rule' => 'x', 'reason' => 'x', 'assigned_at' => now()->subHour(), 'due_at' => now()->subMinutes(5)]);
        PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->aisha->id, 'name' => 'Aishas lead', 'address' => '1 Road', 'source' => 'manual', 'stage' => 'new']);
        PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Called already', 'address' => '2 Road', 'source' => 'manual', 'stage' => 'new'])->forceFill(['first_contacted_at' => now()])->save();

        $this->actingAs($this->sam)->get('http://localhost/agent/new-leads')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('leads/new-leads')->has('items', 2)
            ->where('items.0.name', 'Chloe Martin')->where('items.0.type', 'buyer')->where('items.0.overdue', true)
            ->where('items.1.name', 'Kim Park')->where('items.1.type', 'seller')->where('items.1.open', "/agent/pipeline?deal={$fresh->id}")
            // Sprint 55.1: the numbers at the top and each lead's history.
            ->where('stats.waiting', 2)->where('stats.overdue', 1)
            ->where('items.0.history.1.text', 'Given to '.$this->sam->name.' (x)')->has('items.0.history', 2));
    }

    public function test_principals_see_everyone_filter_by_agent_and_see_reply_times(): void
    {
        PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Kim Park', 'address' => '12 Wren St', 'source' => 'manual', 'stage' => 'new']);
        $this->conversation($this->aisha, null, 'Bea Message');
        LeadAssignment::query()->forceCreate(['agency_id' => $this->agency->id, 'lead_type' => 'deal', 'lead_id' => 999, 'source' => 'x', 'user_id' => $this->sam->id, 'rule' => 'x', 'reason' => 'x',
            'assigned_at' => now()->subHours(2), 'due_at' => now()->subHour(), 'first_reply_at' => now()->subHours(2)->addMinutes(12)]);

        $this->actingAs($this->jess)->get('http://localhost/agency/new-leads')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('items', 2)->where('replyTimes.0.agent', 'Sam')->where('replyTimes.0.minutes', 12));
        $this->actingAs($this->jess)->get("http://localhost/agency/new-leads?agent={$this->aisha->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->has('items', 1)->where('items.0.name', 'Bea Message')->where('items.0.type', 'message'));
    }

    public function test_not_a_lead_and_in_touch_clear_the_queue(): void
    {
        $deal = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Kim Park', 'address' => '12 Wren St', 'source' => 'manual', 'stage' => 'new']);
        $spam = $this->conversation($this->sam, null, 'Spammy');
        $other = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Not one', 'address' => '3 Road', 'source' => 'manual', 'stage' => 'new']);

        $this->actingAs($this->sam)->post("http://localhost/agent/pipeline/{$deal->id}/contacted")->assertSessionHas('status');
        $this->actingAs($this->sam)->post("http://localhost/agent/new-leads/conversations/{$spam->id}/not-a-lead", ['spam' => true])->assertSessionHas('status');
        $this->actingAs($this->sam)->post("http://localhost/agent/new-leads/deals/{$other->id}/not-a-lead")->assertSessionHas('status');

        $this->assertSame('spam', $spam->fresh()?->status);
        $this->assertSame(['lost', 'Not a lead'], [$other->fresh()?->stage, $other->fresh()?->lost_reason]);
        $this->actingAs($this->sam)->get('http://localhost/agent/new-leads')->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0));

        // Another agent's lead can't be cleared.
        $hers = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->aisha->id, 'name' => 'Hers', 'address' => '4 Road', 'source' => 'manual', 'stage' => 'new']);
        $this->actingAs($this->sam)->post("http://localhost/agent/new-leads/deals/{$hers->id}/not-a-lead")->assertNotFound();
    }

    public function test_buyers_sellers_and_people_already_on_the_pipeline_get_the_right_action(): void
    {
        $buyer = $this->conversation($this->sam, null, 'Rahul Mehta');
        $buyer->contact->forceFill(['kind' => 'other'])->save();
        $buyer->messages()->create(['direction' => 'in', 'channel' => 'web', 'sender_kind' => 'contact', 'body' => 'I am interested in buying a property. Please contact me.']);
        $seller = $this->conversation($this->sam, null, 'Sam Seller');
        $deal = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'contact_id' => $seller->contact_id, 'name' => 'Sam Seller', 'address' => '14 Wren St', 'source' => 'manual', 'stage' => 'appraisal_booked']);

        $this->actingAs($this->jess)->get('http://localhost/agency/new-leads')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('agents', fn ($agents) => collect($agents)->firstWhere('name', 'Jess')['role'] === 'principal')
            ->where('items', fn ($items) => collect($items)->firstWhere('name', 'Rahul Mehta')['intent'] === 'buyer'
                && collect($items)->firstWhere('name', 'Sam Seller')['prospect_deal_id'] === $deal->id));

        $this->actingAs($this->jess)->post("http://localhost/agency/new-leads/conversations/{$buyer->id}/buyer")->assertRedirect();
        $this->assertSame('buyer', $buyer->contact->fresh()->kind);
        $this->assertContains('buyer', $buyer->contact->fresh()->tags);
    }

    public function test_intent_is_read_from_what_they_wrote(): void
    {
        $this->assertSame('buyer', NewLeadsController::intent('I am interested in buying a property. Please contact me.'));
        $this->assertSame('seller', NewLeadsController::intent('Booked: Appraisal at your home, Friday'));
        $this->assertSame('seller', NewLeadsController::intent('How much is my house worth?'));
        $this->assertNull(NewLeadsController::intent('Test enquiry'));
    }
}
