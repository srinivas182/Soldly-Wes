<?php

namespace Tests\Feature\Marketplace;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Events\OrderPaid;
use App\Domain\Billing\Models\Order;
use App\Domain\Esign\Models\Envelope;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketplace\HelpBookings;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Marketplace\Models\HelpTaskOffer;
use App\Domain\Shared\Audit\AuditLog;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class WorkTest extends TestCase
{
    use MarketplaceFixtures, RefreshDatabase;

    private Suburb $seaview;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-03-01 10:00', 'Australia/Melbourne'));
        config(['inertia.ssr.enabled' => false, 'services.stripe.secret' => 'sk_test_123']);
        $this->seed([AgencyPlanSeeder::class, SellerPackageSeeder::class]);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC', 'latitude' => '-37.8000000', 'longitude' => '145.0000000']);
        $this->seller = User::factory()->create(['name' => 'Sally Seller']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'state' => 'VIC', 'suburb_id' => $this->seaview->id, 'suburb_name' => 'Seaview', 'postcode' => '3999', 'status' => ListingStatus::Active, 'listed_at' => now()]);
        Notification::fake();
        Storage::fake('local');
        Http::fake([
            'api.stripe.com/v1/customers' => Http::response(['id' => 'cus_1']),
            'api.stripe.com/v1/checkout/sessions/*' => fn () => Http::response(['id' => 'cs_1', 'metadata' => ['help_task_id' => (string) HelpTask::query()->max('id')], 'setup_intent' => ['payment_method' => 'pm_1']]),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.test/cs_1']),
            'api.stripe.com/v1/payment_methods' => Http::response(['id' => 'pm_copy']),
            'api.stripe.com/v1/payment_intents' => Http::response(['id' => 'pi_1', 'status' => 'succeeded']),
            'api.stripe.com/v1/refunds' => Http::response(['id' => 're_1']),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function book(int $agencyId, string $when = '2027-03-06T10:00', string $task = 'host_open_home'): HelpTask
    {
        $this->actingAs($this->seller)->post('/get-help/tasks', [
            'task' => $task, 'property' => 'listing:'.$this->listing->public_id, 'agency_id' => $agencyId,
            'scheduled_for' => $when, 'mobile' => '0412 345 678', 'agree' => true,
        ])->assertRedirect('https://checkout.stripe.test/cs_1');
        $task = HelpTask::query()->latest('id')->firstOrFail();
        $this->get('/get-help/tasks/'.$task->id.'/card/return?session_id=cs_1');

        return $task->refresh();
    }

    private function booked(HelpTask $task, User $agencyUser): HelpTask
    {
        $this->actingAs($agencyUser)->post('/agency/help/jobs/'.$task->id.'/accept')->assertSessionHas('status');
        $task->refresh();
        $envelope = Envelope::query()->findOrFail($task->envelope_id);
        $envelope->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
        app(HelpBookings::class)->envelopeFinished($envelope);

        return $task->refresh();
    }

    public function test_a_booked_open_home_opens_the_inspections_messages_checklist_and_proof_until_it_is_done(): void
    {
        [$harbour, $principal] = $this->helpAgency($this->seaview, ['host_open_home' => 220]);
        $task = $this->book($harbour->id);

        // Before it is booked the agency can't see the listing's inspections.
        $this->actingAs($principal)->get('/agency/inspections')->assertInertia(fn (AssertableInertia $p) => $p->where('listings', []));
        $task = $this->booked($task, $principal);
        $this->assertSame('booked', $task->status);
        $this->actingAs($principal)->get('/agency/inspections')->assertInertia(fn (AssertableInertia $p) => $p->where('listings.0.id', $this->listing->public_id));
        $this->post('/agency/inspections', ['listing' => $this->listing->public_id, 'date' => '2027-03-06', 'start' => '10:00', 'end' => '10:45'])->assertSessionHas('status');

        $this->get('/agency/help/jobs/'.$task->id)->assertInertia(fn (AssertableInertia $p) => $p->component('areas/agency/help-job')
            ->where('job.seller.name', 'Sally Seller')->has('checklist', 4)->where('job.links.0.href', '/agency/inspections'));
        $this->put('/agency/help/jobs/'.$task->id.'/checklist', ['done' => [0, 1]]);
        $this->post('/agency/help/jobs/'.$task->id.'/messages', ['body' => 'I will be there at 9:45.']);
        $this->actingAs($this->seller)->post('/get-help/tasks/'.$task->id.'/messages', ['body' => 'Key is in the lockbox.']);

        // Not before the open home has happened (Sprint 24.3).
        $this->actingAs($principal)->post('/agency/help/jobs/'.$task->id.'/done', ['note' => 'All done', 'groups' => 9, 'feedback' => 'x'])->assertSessionHasErrors('job');
        $this->travelTo(Carbon::parse('2027-03-06 11:00', 'Australia/Melbourne'));
        $this->actingAs($principal)->post('/agency/help/jobs/'.$task->id.'/done', ['note' => 'All done'])->assertSessionHasErrors(['groups', 'feedback']);
        $this->post('/agency/help/jobs/'.$task->id.'/done', ['note' => 'All done', 'groups' => 9, 'feedback' => 'Two keen buyers asked about strata.'])->assertSessionHas('status');

        $this->actingAs($this->seller)->get('/get-help/tasks/'.$task->id)->assertInertia(fn (AssertableInertia $p) => $p->component('help/task')
            ->has('messages', 2)->where('checklist.0.done', true)->where('checklist.2.done', false)->where('task.proof.groups', 9));
        // Access ends when the job is done.
        $this->actingAs($principal)->get('/agency/inspections')->assertInertia(fn (AssertableInertia $p) => $p->where('listings', []));
    }

    public function test_an_agency_suggests_another_time_and_the_seller_takes_it(): void
    {
        [$harbour, $principal] = $this->helpAgency($this->seaview, ['host_open_home' => 220]);
        $task = $this->book($harbour->id);
        $this->actingAs($principal)->post('/agency/help/jobs/'.$task->id.'/suggest', ['suggested_for' => '2027-03-06T13:00'])->assertSessionHas('status');
        $offer = HelpTaskOffer::query()->where('help_task_id', $task->id)->where('agency_id', $harbour->id)->firstOrFail();
        $this->assertSame('suggested', $offer->response);

        $this->actingAs($this->seller)->get('/get-help/tasks/'.$task->id)->assertInertia(fn (AssertableInertia $p) => $p->has('suggestions', 1));
        $this->post('/get-help/tasks/'.$task->id.'/suggestion/'.$offer->id, ['take' => true])->assertSessionHas('status');
        $task->refresh();
        $this->assertSame('agreement_sent', $task->status);
        $this->assertSame('2027-03-06 13:00', $task->scheduled_for?->setTimezone('Australia/Melbourne')->format('Y-m-d H:i'));
    }

    public function test_a_seller_raises_a_problem_and_soldly_charges_part(): void
    {
        [$harbour, $principal] = $this->helpAgency($this->seaview, ['host_open_home' => 220]);
        $task = $this->booked($this->book($harbour->id), $principal);
        $this->travelTo(Carbon::parse('2027-03-06 11:00', 'Australia/Melbourne'));
        $this->post('/agency/help/jobs/'.$task->id.'/done', ['note' => 'Done', 'groups' => 2, 'feedback' => 'Quiet day.']);

        $this->actingAs($this->seller)->post('/get-help/tasks/'.$task->id.'/dispute', ['reason' => 'The agent arrived 30 minutes late.'])->assertSessionHas('status');
        $this->assertSame('disputed', $task->refresh()->status);
        // Disputed jobs are not confirmed automatically.
        $this->travel(3)->days();
        $this->artisan('soldly:help:run');
        $this->assertSame('disputed', $task->refresh()->status);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/trust')->assertInertia(fn (AssertableInertia $p) => $p->has('disputes', 1)->where('disputes.0.reason', 'The agent arrived 30 minutes late.'));
        $this->post('/admin/trust/help/'.$task->id, ['outcome' => 'part', 'amount' => 150, 'note' => 'Late start, part refund.'])->assertSessionHas('status');
        $task->refresh();
        $this->assertSame('confirmed', $task->status);
        $this->assertSame(15000, $task->charged_cents);
        $this->assertSame(2250, $task->fee_cents);
        $this->assertTrue(AuditLog::query()->where('event', 'help_task.resolved')->exists());
    }

    public function test_an_urgent_job_taken_by_another_agency_needs_the_seller_to_confirm_and_gives_up_after_two_hours(): void
    {
        [$harbour] = $this->helpAgency($this->seaview, ['host_open_home' => 220]);
        [, $bayUser] = $this->helpAgency($this->seaview, ['host_open_home' => 260], 'Bay Agents');
        $task = $this->book($harbour->id, '2027-03-02T11:00');
        $this->actingAs($bayUser)->post('/agency/help/jobs/'.$task->id.'/accept')->assertSessionHas('status');
        $this->assertSame('approve', $task->refresh()->status);
        $this->actingAs($this->seller)->post('/get-help/tasks/'.$task->id.'/approve')->assertSessionHas('status');
        $this->assertSame('agreement_sent', $task->refresh()->status);

        // Nobody answers another urgent job: given up within two hours.
        $other = $this->book($harbour->id, '2027-03-02T15:00');
        $this->travel(61)->minutes();
        $this->artisan('soldly:help:run');
        $this->assertSame('unmatched', $other->refresh()->status);
    }

    public function test_agents_see_their_agencys_job_requests_and_can_accept(): void
    {
        [$harbour] = $this->helpAgency($this->seaview, ['host_open_home' => 220]);
        $agent = User::factory()->memberOf($harbour, AgencyRole::Agent)->create();
        AgentProfile::acrossAgencies()->create(['agency_id' => $harbour->id, 'user_id' => $agent->id, 'slug' => 'ash-agent', 'licence_number' => '2012345', 'licence_state' => 'VIC', 'marketplace' => true]);
        $task = $this->book($harbour->id);

        $this->actingAs($agent)->get('/agent/jobs')->assertInertia(fn (AssertableInertia $p) => $p->component('areas/agency/help-jobs')->where('base', '/agent/jobs')->has('requests', 1));
        $this->post('/agent/jobs/'.$task->id.'/accept')->assertSessionHas('status');
        $this->assertSame($agent->id, $task->refresh()->agent?->user_id);
        $this->get('/agent/jobs/'.$task->id)->assertOk();
    }

    public function test_the_signboard_add_on_books_a_board_and_the_sale_books_its_removal(): void
    {
        [$harbour, $principal] = $this->helpAgency($this->seaview, ['signboard' => 120]);
        $order = Order::query()->create(['kind' => OrderKind::SellerPackage, 'user_id' => $this->seller->id, 'listing_id' => $this->listing->id, 'buyer_name' => 'Sally', 'buyer_email' => $this->seller->email,
            'subtotal_cents' => 9900, 'total_cents' => 9900, 'gst_cents' => 900]);
        $order->items()->create(['description' => 'Signboard', 'unit_price_cents' => 9900, 'total_cents' => 9900, 'is_addon' => true,
            'seller_package_id' => SellerPackage::query()->where('slug', 'signboard')->value('id')]);
        OrderPaid::dispatch($order);

        $task = HelpTask::query()->where('task_type', 'signboard')->firstOrFail();
        $this->assertSame('offered', $task->status);
        $this->assertTrue($task->assisted);
        $this->actingAs($principal)->post('/agency/help/jobs/'.$task->id.'/accept');
        $this->assertSame('booked', $task->refresh()->status);
        $this->post('/agency/help/jobs/'.$task->id.'/done', ['note' => 'Board up'])->assertSessionHasErrors('photo');
        $this->post('/agency/help/jobs/'.$task->id.'/done', ['note' => 'Board up', 'photo' => UploadedFile::fake()->image('board.jpg')])->assertSessionHas('status');
        $this->actingAs($this->seller)->post('/get-help/tasks/'.$task->id.'/confirm');
        $this->assertSame('confirmed', $task->refresh()->status);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'payment_intents'));
        $this->get('/get-help/tasks/'.$task->id.'/photo')->assertOk();

        $this->listing->forceFill(['status' => ListingStatus::Sold])->save();
        $this->artisan('soldly:outbox:dispatch');
        $removal = HelpTask::query()->where('parent_id', $task->id)->firstOrFail();
        $this->assertSame('remove', $removal->stage);
        $this->assertSame('booked', $removal->status);
        $this->assertSame($harbour->id, $removal->agency_id);
    }
}
