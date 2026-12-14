<?php

namespace Tests\Feature\AgentTools;

use App\Domain\Ads\AdCampaign;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\AgentTools\AgentTools;
use App\Domain\AgentTools\HqControls;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\NoAiClient;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Models\ContactConsent;
use App\Domain\Inbox\Inbox;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Newsletter\Newsletter;
use App\Domain\Newsletter\Newsletters;
use App\Domain\Plans\FollowUpPlans;
use App\Domain\Plans\PlanEnrolment;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 33.9: agency and HQ controls over the agent tools. */
class AgentToolsControlsTest extends TestCase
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
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test', 'mail.from.address' => 'hello@soldly.test', 'inbox.inbound_domain' => 'in.soldly.test',
            'messaging.twilio.account_sid' => 'AC123', 'messaging.twilio.auth_token' => 'tok', 'messaging.twilio.sms_from' => '+61400000000', 'services.stripe.secret' => 'sk_test']);
        Storage::fake(config('filesystems.default'));
        Notification::fake();
        Mail::fake();
        Http::fake(['*' => Http::response(['sid' => 'SM1', 'status' => 'queued', 'id' => 'ii_1'], 201)]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->app->instance(AiClient::class, new NoAiClient);
        Carbon::setTestNow(Carbon::parse('2027-06-07 10:00', 'Australia/Sydney'));
        $this->agency = Agency::factory()->create(['name' => 'Real Estate Geelong', 'licence_state' => 'VIC', 'stripe_customer_id' => 'cus_1']);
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

    private function contact(string $name, string $email, ?User $agent, array $extra = []): Contact
    {
        $c = Contact::query()->create(['agency_id' => $this->agency->id, 'name' => $name, 'email' => $email, 'kind' => 'buyer', 'source' => 'manual', 'agent_id' => $agent?->id, ...$extra]);
        ContactConsent::query()->create(['contact_id' => $c->id, 'purpose' => 'marketing', 'channel' => null, 'source' => 'manual', 'given_at' => now()]);

        return $c;
    }

    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => null, 'status' => ListingStatus::Active, 'listed_at' => now(), 'lead_agent_id' => $this->sam->id,
            'street_number' => '12', 'street_name' => 'Bay St', 'suburb_name' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', ...$attributes]);
    }

    public function test_tools_switch_for_everyone_or_one_agent_and_hq_sets_the_plan_default(): void
    {
        $tools = app(AgentTools::class);
        $this->assertTrue($tools->enabled($this->agency->id, $this->sam->id, 'plans')); // all on by default
        $this->actingAs($this->sam)->put('/agency/agent-tools/switch', ['tool' => 'plans', 'user_id' => null, 'value' => 'off'])->assertForbidden();

        $this->actingAs($this->principal)->put('/agency/agent-tools/switch', ['tool' => 'plans', 'user_id' => null, 'value' => 'off'])->assertSessionHas('status');
        $this->actingAs($this->principal)->put('/agency/agent-tools/switch', ['tool' => 'plans', 'user_id' => $this->jo->id, 'value' => 'on'])->assertSessionHas('status');
        $this->actingAs($this->sam)->get('/agent/plans')->assertForbidden();
        $this->actingAs($this->jo)->get('/agent/plans')->assertOk(); // Jo's own setting wins
        $this->actingAs($this->sam)->get('/agent')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.toolsOff', ['plans']));

        $plans = app(FollowUpPlans::class);
        $plan = $plans->save($this->agency, $this->principal, ['name' => 'Check in', 'trigger' => 'manual', 'steps' => [['type' => 'task', 'title' => 'Call']]]);
        $this->assertNull($plans->enrol($plan, $this->contact('Bea', 'bea@x.test', $this->sam), $this->sam->id));
        $this->assertNotNull($plans->enrol($plan, $this->contact('Ola', 'ola@x.test', $this->jo), $this->jo->id));

        // Booking switched off for Sam: his public booking page is gone.
        AgentSite::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'slug' => 'sam-agent', 'published' => true]);
        $this->get(self::SITE.'/agents/sam-agent/book')->assertOk();
        $tools->set($this->agency, $this->sam, 'booking', false, $this->principal);
        $this->get(self::SITE.'/agents/sam-agent/book')->assertNotFound();

        // HQ: ads off on agencies with no plan; the agency can't switch on what the plan leaves out (Sprint 38.2).
        app(Settings::class)->set('agent_tools.off_by_plan', ['none' => ['ads']]);
        $this->assertFalse($tools->enabled($this->agency->id, $this->jo->id, 'ads'));
        $this->actingAs($this->jo)->get('/agent/ads')->assertForbidden();
        $tools->set($this->agency, null, 'ads', true, $this->principal);
        $this->assertFalse($tools->enabled($this->agency->id, $this->jo->id, 'ads'));
        $this->actingAs($this->principal)->get('/agency/agent-tools')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/agent-tools')->where('everyone.plans', false)->where('team.1.name', 'Jo Agent')->where('team.1.overrides.plans', true)->where('defaults.ads', false));
    }

    public function test_limits_on_ad_budgets_and_texts_and_who_may_spend_without_asking(): void
    {
        $this->actingAs($this->principal)->put('/agency/agent-tools/controls', ['ad_budget_per_agent' => 500, 'texts_per_agent' => 1, 'spend_without_approval' => [$this->jo->id, 999999], 'newsletter_approval' => true])
            ->assertSessionHas('status');
        $controls = app(AgentTools::class)->controls($this->agency->id);
        $this->assertSame([50000, 1, [$this->jo->id], true], [$controls->ad_budget_per_agent_cents, $controls->texts_per_agent, $controls->spend_without_approval, $controls->newsletter_approval]);

        $listing = $this->listing();
        $this->actingAs($this->sam)->post('/agent/ads', ['listing' => $listing->public_id]);
        $ad = AdCampaign::query()->sole();
        $ad->forceFill(['budget_cents' => 60000])->save();
        $this->actingAs($this->sam)->post("/agent/ads/{$ad->id}/submit")->assertSessionHasErrors('budget');
        $ad->forceFill(['budget_cents' => 40000])->save();
        $this->actingAs($this->sam)->post("/agent/ads/{$ad->id}/submit")->assertSessionHasNoErrors();
        $this->assertSame('waiting', $ad->refresh()->status);

        $joListing = $this->listing(['lead_agent_id' => $this->jo->id, 'street_number' => '9']);
        $this->actingAs($this->jo)->post('/agent/ads', ['listing' => $joListing->public_id]);
        $joAd = AdCampaign::query()->latest('id')->firstOrFail();
        $this->actingAs($this->jo)->post("/agent/ads/{$joAd->id}/submit");
        $this->assertSame(['live', $this->jo->id], [$joAd->refresh()->status, $joAd->approved_by]); // trusted: no approval needed

        // One text a month for each agent.
        $bea = $this->contact('Bea', 'bea@x.test', $this->sam, ['mobile' => '+61412345678']);
        $inbox = app(Inbox::class);
        $conversation = $inbox->conversationFor(['agency_id' => $this->agency->id, 'owner_user_id' => null], $bea, null, 'manual', false);
        $inbox->reply($conversation, $this->sam, 'First', 'sms');
        try {
            $inbox->reply($conversation->refresh(), $this->sam, 'Second', 'sms');
            $this->fail('the second text should be refused');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('You’ve sent your 1 texts for this month', (string) collect($e->errors())->flatten()->first());
        }

        // Agents' newsletters wait for approval.
        $newsletter = app(Newsletters::class)->start($this->agency, $this->sam, 'check_in');
        $this->actingAs($this->sam)->post("/agent/newsletters/{$newsletter->id}/send")->assertSessionHas('status', 'Sent to your principal to approve.');
        Mail::assertNothingSent();
        $this->actingAs($this->sam)->post("/agent/newsletters/{$newsletter->id}/approve")->assertForbidden();
        $this->actingAs($this->principal)->post("/agency/newsletters/{$newsletter->id}/approve")->assertSessionHas('status');
        $this->assertSame('sent', $newsletter->refresh()->status);
    }

    public function test_when_an_agent_leaves_their_work_stays_with_the_agency(): void
    {
        $bea = $this->contact('Bea', 'bea@x.test', $this->sam, ['private' => true]);
        $listing = $this->listing();
        $deal = new PipelineDeal(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Vic', 'address' => '9 Hill Rd', 'source' => 'manual', 'stage' => 'appraised']);
        $deal->save();
        $plans = app(FollowUpPlans::class);
        $own = $plans->save($this->agency, $this->sam, ['name' => 'Sam’s plan', 'trigger' => 'manual', 'steps' => [['type' => 'task', 'title' => 'Call']]]);
        $plans->approve($own, $this->principal);
        $enrolment = $plans->enrol($own, $bea, $this->sam->id);
        $site = AgentSite::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'slug' => 'sam-agent', 'published' => true]);
        $site->forceFill(['domain' => 'samsells.com.au'])->save();

        $this->actingAs($this->jo)->post('/agency/agent-tools/leave', ['leaving' => $this->sam->id, 'to' => $this->jo->id])->assertForbidden();
        $this->actingAs($this->principal)->post('/agency/agent-tools/leave', ['leaving' => $this->sam->id, 'to' => $this->sam->id])->assertSessionHasErrors('to');
        $this->actingAs($this->principal)->post('/agency/agent-tools/leave', ['leaving' => $this->sam->id, 'to' => $this->jo->id])->assertSessionHas('status');

        $this->assertSame([$this->jo->id, false], [$bea->refresh()->agent_id, $bea->private]);
        $this->assertSame([$this->jo->id, $this->jo->id, $this->jo->id], [$listing->refresh()->lead_agent_id, $deal->refresh()->agent_id, $own->refresh()->user_id]);
        $this->assertSame($this->jo->id, PlanEnrolment::query()->find($enrolment?->id)?->agent_id);
        $this->assertSame([false, null], [(bool) $site->refresh()->published, $site->domain]);
        $this->assertSame('removed', DB::table('agency_user')->where('agency_id', $this->agency->id)->where('user_id', $this->sam->id)->value('status'));
        $this->assertNull($this->sam->roleIn($this->agency->id));
    }

    public function test_agents_take_their_private_contacts_only_with_approval(): void
    {
        $this->contact('Private Pat', 'pat@x.test', $this->sam, ['private' => true, 'mobile' => '+61412000000']);
        $this->contact('=cmd()', 'formula@x.test', $this->sam, ['private' => true]);
        $this->contact('Shared Sue', 'sue@x.test', $this->sam);

        $this->actingAs($this->sam)->get('/agent/contacts-export')->assertForbidden();
        $this->actingAs($this->sam)->post('/agent/contacts-export')->assertSessionHas('status');
        $this->actingAs($this->sam)->get('/agent/contacts')->assertInertia(fn (AssertableInertia $page) => $page->where('export', 'waiting'));
        $request = (int) DB::table('contact_export_requests')->value('id');
        $this->actingAs($this->sam)->post("/agency/agent-tools/exports/{$request}", ['approve' => true])->assertForbidden();
        $this->actingAs($this->principal)->post("/agency/agent-tools/exports/{$request}", ['approve' => true])->assertSessionHas('status');

        $csv = $this->actingAs($this->sam)->get('/agent/contacts-export')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8')->getContent();
        $this->assertIsString($csv);
        $this->assertStringContainsString('"Private Pat",pat@x.test,+61412000000', $csv); // phone numbers stay as they are
        $this->assertStringContainsString("'=cmd()", $csv); // spreadsheet formulas are neutralised
        $this->assertStringNotContainsString('Shared Sue', $csv);
        $this->actingAs($this->sam)->get('/agent/contacts-export')->assertForbidden(); // once
    }

    public function test_hq_pauses_sending_over_the_complaint_limit_switches_agencies_off_and_sees_usage(): void
    {
        $hq = app(HqControls::class);
        $newsletter = Newsletter::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'kind' => 'one_off', 'subject' => 'Hi', 'status' => 'sent', 'sent_at' => now(),
            'blocks' => [['type' => 'text', 'text' => 'Hi']]]);
        foreach (range(1, 200) as $i) {
            $c = Contact::query()->create(['agency_id' => $this->agency->id, 'name' => "P{$i}", 'email' => "p{$i}@x.test", 'kind' => 'buyer', 'source' => 'manual']);
            DB::table('newsletter_recipients')->insert(['newsletter_id' => $newsletter->id, 'contact_id' => $c->id, 'token' => str_pad((string) $i, 40, 'a'), 'sent_at' => now(),
                'complained_at' => $i === 1 ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->assertSame(0.5, $hq->health()[0]['complaint_percent']);
        $this->assertSame(1, $hq->enforce());
        $this->assertSame(0, $hq->enforce()); // already paused
        $paused = app(AgentTools::class)->sendingPaused($this->agency->id);
        $this->assertStringContainsString('0.5% of people marked emails as spam', (string) $paused);

        $this->contact('Bea', 'bea@x.test', $this->sam);
        $next = app(Newsletters::class)->start($this->agency, $this->principal, 'check_in');
        $this->actingAs($this->principal)->post("/agency/newsletters/{$next->id}/send")->assertSessionHasErrors('send');

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/agent-tools')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/agent-tools')->where('health.0.agency', 'Real Estate Geelong')->where('health.0.paused', $paused));
        $this->actingAs($this->principal)->get('/admin/agent-tools')->assertForbidden();
        $this->actingAs($admin)->post("/admin/agent-tools/sending/{$this->agency->id}", ['paused' => false])->assertSessionHas('status');
        $this->assertNull(app(AgentTools::class)->sendingPaused($this->agency->id));

        // Switch the agency's tools off with a reason, and back on.
        $this->actingAs($admin)->post('/admin/agent-tools/switch-off', ['agency_id' => $this->agency->id, 'reason' => 'Spam reports from Meta'])->assertSessionHas('status');
        $this->actingAs($this->sam)->get('/agent/contacts')->assertForbidden();
        $this->assertSame('Spam reports from Meta', app(AgentTools::class)->suspended($this->agency->id, $this->sam->id));
        $this->actingAs($admin)->post('/admin/agent-tools/switch-on/'.DB::table('tool_suspensions')->value('id'))->assertSessionHas('status');
        $this->actingAs($this->sam)->get('/agent/contacts')->assertOk();

        // Usage and revenue, and own numbers billed at HQ's price.
        DB::table('agent_numbers')->insert(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'number' => '+61491570006', 'sid' => 'PN1', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('message_usage')->insert(['agency_id' => $this->agency->id, 'period' => '2027-06', 'channel' => 'sms', 'segments' => 42, 'created_at' => now(), 'updated_at' => now()]);
        $usage = collect($hq->usage('2027-06'))->firstWhere('agency_id', $this->agency->id);
        $this->assertSame([42, 1], [$usage['texts'] ?? null, $usage['numbers'] ?? null]);
        $this->assertSame(0, $hq->billNumbers('2027-06')); // free until HQ sets a price
        $this->actingAs($admin)->put('/admin/agent-tools/prices', ['number_cents' => 900, 'unsubscribe_percent' => 2, 'complaint_percent' => 0.3])->assertSessionHas('status');
        $this->assertSame(1, $hq->billNumbers('2027-06'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/invoiceitems') && (int) $r['amount'] === 900);
    }
}
