<?php

namespace Tests\Feature\Plans;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agent\Models\Task;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Workspace\ContactTimeline;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Mail\ConversationMessageMail;
use App\Domain\Inbox\Models\Message;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Plans\FollowUpPlan;
use App\Domain\Plans\FollowUpPlans;
use App\Domain\Plans\PlanEnrolment;
use App\Domain\Plans\SendingHours;
use App\Domain\Storefront\Models\Storefront;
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

/** Sprint 33.4: follow-up plans that go from the agent and stop the moment someone responds. */
class FollowUpPlansTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test', 'inbox.inbound_domain' => 'in.soldly.test', 'mail.from.address' => 'hello@soldly.test']);
        Notification::fake();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        // Monday 15 March 2027, 10am in Melbourne.
        Carbon::setTestNow(Carbon::parse('2027-03-15 10:00', 'Australia/Melbourne'));
        $this->agency = Agency::factory()->create(['name' => 'Real Estate Geelong', 'licence_state' => 'VIC']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Real Estate Geelong', 'slug' => 'geelong']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Jess Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function listing(): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => null, 'status' => ListingStatus::Active, 'listed_at' => now(), 'lead_agent_id' => $this->sam->id,
            'street_number' => '12', 'street_name' => 'Bay St', 'suburb_name' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220']);
    }

    private function plan(string $key): FollowUpPlan
    {
        app(FollowUpPlans::class)->ensureLibrary($this->agency);

        return FollowUpPlan::query()->where('agency_id', $this->agency->id)->where('key', $key)->sole();
    }

    private function contact(array $attributes = []): Contact
    {
        return Contact::query()->create(['agency_id' => $this->agency->id, 'name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'mobile' => '+61412345678', 'kind' => 'buyer', 'source' => 'manual', 'agent_id' => $this->sam->id, ...$attributes]);
    }

    public function test_ready_made_plans_wait_for_a_principal_to_approve_the_wording(): void
    {
        $this->actingAs($this->sam)->get('/agent/plans')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agent/plans')->has('plans', 6)->where('plans.0.approved', false)->where('can_approve', false));
        $plan = $this->plan('new_enquiry');
        $this->assertNull(app(FollowUpPlans::class)->enrol($plan, $this->contact(), $this->sam->id)); // nothing until approved

        $this->actingAs($this->sam)->post("/agent/plans/{$plan->id}/approve")->assertForbidden();
        $this->actingAs($this->sam)->put("/agent/plans/{$plan->id}", ['name' => 'Mine now', 'trigger' => 'enquiry', 'steps' => [['type' => 'task', 'title' => 'Call']]])->assertForbidden();

        $this->actingAs($this->principal)->get('/agency/plans')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/plans')->where('can_approve', true)->where('waiting', 6));
        $this->actingAs($this->principal)->post("/agency/plans/{$plan->id}/approve")->assertSessionHas('status');
        $this->assertNotNull($plan->refresh()->approved_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'plan.approved']);

        // An agent's own plan also needs approval; a principal's change is approved as it is saved.
        $this->actingAs($this->sam)->post('/agent/plans', ['name' => 'My check-in', 'trigger' => 'manual', 'steps' => [
            ['type' => 'email', 'subject' => 'Hi {first_name}', 'body' => 'Just checking in. {agent_name}'], ['type' => 'wait', 'days' => 2], ['type' => 'task', 'title' => 'Call {first_name}'],
        ]])->assertSessionHas('status', 'Plan saved. It starts once your principal approves the wording.');
        $own = FollowUpPlan::query()->where('name', 'My check-in')->sole();
        $this->assertSame($this->sam->id, $own->user_id);
        $this->assertNull($own->approved_at);
        $this->actingAs($this->principal)->put("/agency/plans/{$plan->id}", ['name' => 'New buyer enquiry', 'trigger' => 'enquiry', 'steps' => [['type' => 'task', 'title' => 'Call {first_name}']]]);
        $this->assertNotNull($plan->refresh()->approved_at);
        $this->actingAs($this->sam)->post('/agent/plans', ['name' => 'Bad', 'trigger' => 'manual', 'steps' => [['type' => 'email', 'subject' => '', 'body' => '']]])->assertSessionHasErrors('steps.0');
        $this->actingAs($this->sam)->delete("/agent/plans/{$plan->id}")->assertForbidden(); // ready-made plans can only be switched off
    }

    public function test_an_enquiry_starts_the_plan_which_emails_from_the_agent_and_stops_when_they_reply(): void
    {
        $plan = $this->plan('new_enquiry');
        app(FollowUpPlans::class)->approve($plan, $this->principal);
        $listing = $this->listing();
        app(ListingEnquiries::class)->receive($listing, ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'phone' => '0412 345 678', 'message' => 'Is it available?'], EnquirySource::Storefront);
        $this->artisan('soldly:outbox:dispatch')->assertSuccessful();

        $enrolment = PlanEnrolment::query()->sole();
        $this->assertSame($this->sam->id, $enrolment->agent_id);
        $this->assertSame($listing->id, $enrolment->listing_id);

        $this->assertSame(2, app(FollowUpPlans::class)->run()); // the email and the task, then it waits
        Mail::assertSent(ConversationMessageMail::class, function (ConversationMessageMail $mail) use ($listing) {
            $envelope = $mail->envelope();
            $headers = $mail->headers()->text;

            return $mail->hasTo('bea@buyer.test') && $envelope->subject === 'Thanks for asking about '.$listing->displayAddress()
                && isset($headers['List-Unsubscribe']) && str_contains($headers['List-Unsubscribe'], '/plans/unsubscribe/');
        });
        $message = Message::query()->where('direction', 'out')->sole();
        $this->assertStringStartsWith('Hi Bea,', $message->body);
        $this->assertSame($enrolment->id, $message->meta['plan_enrolment'] ?? null);
        $this->assertNull(Enquiry::query()->withoutGlobalScopes()->sole()->first_replied_at); // an automated email is not the agent replying
        $this->assertSame('Call Bea about '.$listing->displayAddress(), Task::query()->sole()->title);
        $enrolment->refresh();
        $this->assertSame(3, $enrolment->step);
        $this->assertTrue($enrolment->next_at->isSameDay(now()->addDays(3)));

        // They reply: the plan stops before the second email.
        DB::table('messages')->insert(['conversation_id' => $message->conversation_id, 'direction' => 'in', 'channel' => 'email', 'body' => 'Yes please', 'sender_kind' => 'contact', 'status' => 'received', 'created_at' => now()->addHour(), 'updated_at' => now()->addHour()]);
        Carbon::setTestNow(now()->addDays(3)->addMinute());
        app(FollowUpPlans::class)->run();
        $this->assertSame(['stopped', 'They replied'], [$enrolment->refresh()->status, $enrolment->stop_reason]);
        $this->assertSame(1, Message::query()->where('direction', 'out')->count());

        $items = collect(app(ContactTimeline::class)->for(Contact::query()->sole()));
        $this->assertTrue($items->contains(fn ($i) => $i['kind'] === 'plan' && $i['title'] === 'Started follow-up plan: New buyer enquiry' && $i['detail'] === 'Stopped: They replied'));
        $this->assertTrue($items->contains(fn ($i) => $i['title'] === 'Email sent by a follow-up plan'));
    }

    public function test_marketing_steps_need_consent_texts_wait_for_calling_hours_and_one_message_a_day(): void
    {
        $plans = app(FollowUpPlans::class);
        $plan = $plans->save($this->agency, $this->principal, ['name' => 'Nurture', 'trigger' => 'manual', 'steps' => [
            ['type' => 'email', 'subject' => 'Market update', 'body' => 'Hi {first_name}', 'marketing' => true],
            ['type' => 'email', 'subject' => 'About your enquiry', 'body' => 'Hi again {first_name}'],
            ['type' => 'email', 'subject' => 'One more', 'body' => 'Third'],
        ]]);
        $contact = $this->contact();
        $enrolment = $plans->enrol($plan, $contact, $this->sam->id);
        $this->assertNotNull($enrolment);
        $this->assertNull($plans->enrol($plan, $contact, $this->sam->id)); // not twice

        $plans->run();
        $first = DB::table('plan_sends')->orderBy('id')->first();
        $this->assertSame(['skipped', 'No marketing consent'], [$first?->result, $first?->detail]);
        $this->assertSame(1, Message::query()->where('direction', 'out')->count()); // the second step went; the third waits a day
        $this->assertTrue($enrolment->refresh()->next_at->greaterThan(now()->addHours(19)));

        // Texts wait for calling hours in the person's state: Sunday becomes Monday 9am; public holidays too.
        $sunday = Carbon::parse('2027-03-21 11:00', 'Australia/Melbourne');
        $this->assertSame('2027-03-22 09:00', SendingHours::next($sunday, 'Australia/Melbourne', 'VIC')->setTimezone('Australia/Melbourne')->format('Y-m-d H:i'));
        $late = Carbon::parse('2027-03-20 17:30', 'Australia/Melbourne'); // Saturday after 5pm
        $this->assertSame('2027-03-22 09:00', SendingHours::next($late, 'Australia/Melbourne', 'VIC')->setTimezone('Australia/Melbourne')->format('Y-m-d H:i'));
        config(['sale.holidays' => ['ALL' => ['2027-03-22'], 'VIC' => []]]);
        $this->assertSame('2027-03-23 09:00', SendingHours::next($sunday, 'Australia/Melbourne', 'VIC')->setTimezone('Australia/Melbourne')->format('Y-m-d H:i'));
        $this->assertSame('2027-03-23 09:00', SendingHours::next($sunday, 'Australia/Brisbane', 'QLD')->setTimezone('Australia/Brisbane')->format('Y-m-d H:i')); // 9am in the person's own time zone
    }

    public function test_the_unsubscribe_link_opts_them_out_and_stops_every_plan(): void
    {
        $plans = app(FollowUpPlans::class);
        $plan = $plans->save($this->agency, $this->principal, ['name' => 'Check in', 'trigger' => 'manual', 'steps' => [['type' => 'wait', 'days' => 2], ['type' => 'email', 'subject' => 'Hi', 'body' => 'Hi']]]);
        $enrolment = $plans->enrol($plan, $this->contact(), $this->sam->id);
        $this->assertNotNull($enrolment);

        $this->get('/plans/unsubscribe/'.$enrolment->id)->assertForbidden(); // must be signed
        $this->get(URL::signedRoute('plans.unsubscribe', ['enrolment' => $enrolment->id]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('campaigns/unsubscribed')->where('agency', 'Real Estate Geelong'));
        $this->assertNotNull(Contact::query()->sole()->opted_out_at);
        $this->assertSame(['stopped', 'Unsubscribed'], [$enrolment->refresh()->status, $enrolment->stop_reason]);
    }

    public function test_agents_add_people_to_plans_from_the_contact_page_and_stop_them(): void
    {
        $plans = app(FollowUpPlans::class);
        $plan = $this->plan('renter_to_buyer');
        $contact = $this->contact();
        $this->actingAs($this->sam)->post("/agent/contacts/{$contact->id}/plans", ['plan_id' => $plan->id])->assertStatus(422); // not approved yet
        $plans->approve($plan, $this->principal);

        $this->actingAs($this->sam)->post("/agent/contacts/{$contact->id}/plans", ['plan_id' => $plan->id])->assertSessionHas('status', 'Added to Renter thinking of buying.');
        $this->actingAs($this->sam)->get("/agent/contacts/{$contact->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.active.0.plan', 'Renter thinking of buying')->where('plans.available.0.name', 'Renter thinking of buying'));
        $this->actingAs($this->principal)->get("/agency/contacts/{$contact->id}")->assertInertia(fn (AssertableInertia $page) => $page->has('plans.active', 1));

        // Someone else's private contact can't be added by Sam.
        $jo = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $hidden = $this->contact(['email' => 'hidden@x.test', 'mobile' => null, 'agent_id' => $jo->id, 'private' => true]);
        $this->actingAs($this->sam)->post("/agent/contacts/{$hidden->id}/plans", ['plan_id' => $plan->id])->assertNotFound();

        $enrolment = PlanEnrolment::query()->sole();
        $this->actingAs($this->sam)->post("/agent/plan-enrolments/{$enrolment->id}/stop")->assertSessionHas('status');
        $this->assertSame(['stopped', 'Stopped by Sam Agent'], [$enrolment->refresh()->status, $enrolment->stop_reason]);

        // Switching a plan off stops people at their next step.
        $again = Contact::query()->create(['agency_id' => $this->agency->id, 'name' => 'Ola', 'email' => 'ola@x.test', 'kind' => 'buyer', 'source' => 'manual', 'agent_id' => $this->sam->id]);
        $second = $plans->enrol($plan, $again, $this->sam->id);
        $this->actingAs($this->principal)->post("/agency/plans/{$plan->id}/active", ['active' => false])->assertSessionHas('status');
        $plans->run();
        $this->assertSame('stopped', $second?->refresh()->status);
    }

    public function test_appraisals_not_listed_and_no_shows_start_their_plans(): void
    {
        $plans = app(FollowUpPlans::class);
        foreach (['appraisal_nurture', 'open_home_no_show'] as $key) {
            $plans->approve($this->plan($key), $this->principal);
        }
        $vendor = $this->contact(['name' => 'Vic Vendor', 'email' => 'vic@x.test', 'mobile' => null, 'kind' => 'vendor']);
        $dealId = DB::table('pipeline_deals')->insertGetId(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'contact_id' => $vendor->id, 'name' => 'Vic Vendor',
            'address' => '3 Hill Rd', 'stage' => 'appraised', 'stage_changed_at' => now()->subDays(8), 'source' => 'manual', 'created_at' => now()->subDays(20), 'updated_at' => now()]);

        $listing = $this->listing();
        $buyer = $this->contact();
        $inspectionId = DB::table('inspections')->insertGetId(['listing_id' => $listing->id, 'starts_at' => now()->subDay()->subHour(), 'ends_at' => now()->subDay(), 'type' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('inspection_bookings')->insert(['inspection_id' => $inspectionId, 'contact_id' => $buyer->id, 'status' => 'no_show', 'people' => 1, 'source' => 'storefront', 'token' => str_repeat('a', 40), 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(2, $plans->scan());
        $this->assertSame(0, $plans->scan()); // never twice
        $this->assertSame($dealId, PlanEnrolment::query()->where('contact_id', $vendor->id)->sole()->pipeline_deal_id);

        // The deal is listed: the nurture plan stops.
        DB::table('pipeline_deals')->where('id', $dealId)->update(['listing_id' => $listing->id]);
        $plans->run();
        $this->assertSame('Listed', PlanEnrolment::query()->where('contact_id', $vendor->id)->sole()->stop_reason);
        Mail::assertSent(ConversationMessageMail::class, fn (ConversationMessageMail $m) => $m->hasTo('bea@buyer.test') && $m->envelope()->subject === 'Sorry we missed you at '.$listing->displayAddress());
    }
}
