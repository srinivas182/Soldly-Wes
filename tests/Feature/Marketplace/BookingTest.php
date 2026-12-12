<?php

namespace Tests\Feature\Marketplace;

use App\Domain\Esign\Models\Envelope;
use App\Domain\Esign\Models\EnvelopeSigner;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketplace\HelpBookings;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Marketplace\Models\HelpTaskOffer;
use App\Domain\Marketplace\Notifications\HelpTaskNotice;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use MarketplaceFixtures, RefreshDatabase;

    private Suburb $seaview;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        // Monday 1 March 2027, 10am in Melbourne.
        Carbon::setTestNow(Carbon::parse('2027-03-01 10:00', 'Australia/Melbourne'));
        config(['inertia.ssr.enabled' => false, 'services.stripe.secret' => 'sk_test_123']);
        $this->seed([AgencyPlanSeeder::class, SellerPackageSeeder::class]);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC', 'latitude' => '-37.8000000', 'longitude' => '145.0000000']);
        $this->seller = User::factory()->create(['name' => 'Sally Seller']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'state' => 'VIC', 'suburb_id' => $this->seaview->id, 'suburb_name' => 'Seaview', 'postcode' => '3999', 'status' => ListingStatus::Active, 'listed_at' => now()]);
        Notification::fake();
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
        $this->get('/get-help/tasks/'.$task->id.'/card/return?session_id=cs_1')->assertRedirect('/get-help/tasks/'.$task->id);

        return $task->refresh();
    }

    public function test_a_seller_sees_the_ranked_shortlist_books_signs_and_pays_only_when_done(): void
    {
        [$harbour, $principal] = $this->helpAgency($this->seaview, ['host_open_home' => 220]);
        $this->helpAgency($this->seaview, ['host_open_home' => 260], 'Bay Agents');

        $this->actingAs($this->seller)->get('/get-help?task=host_open_home&property=listing:'.$this->listing->public_id)
            ->assertInertia(fn (AssertableInertia $p) => $p->component('help/index')->has('shortlist.top', 2)->where('shortlist.top.0.name', 'Harbour Realty')
                ->where('shortlist.top.0.price', '$220')->where('shortlist.included', false)->has('shortlist.why'));

        // A time outside the agency's hours is refused.
        $this->post('/get-help/tasks', ['task' => 'host_open_home', 'property' => 'listing:'.$this->listing->public_id, 'agency_id' => $harbour->id,
            'scheduled_for' => '2027-03-07T10:00', 'mobile' => '0412345678', 'agree' => true])->assertSessionHasErrors('scheduled_for');

        $task = $this->book($harbour->id);
        $this->assertSame('offered', $task->status);
        $this->assertSame('pm_1', $task->stripe_payment_method);
        $this->assertFalse($task->urgent);
        $offer = HelpTaskOffer::query()->where('help_task_id', $task->id)->where('rank', 1)->firstOrFail();
        $this->assertSame($harbour->id, $offer->agency_id);
        // Four business hours: Monday 2pm Melbourne.
        $this->assertSame('2027-03-01 14:00', $offer->expires_at?->setTimezone('Australia/Melbourne')->format('Y-m-d H:i'));
        $this->assertSame(1, HelpTaskOffer::query()->where('help_task_id', $task->id)->whereNotNull('offered_at')->count());
        Notification::assertSentTo($principal, HelpTaskNotice::class);

        $this->actingAs($principal)->get('/agency/help/jobs')->assertInertia(fn (AssertableInertia $p) => $p->component('areas/agency/help-jobs')->has('requests', 1));
        $this->post('/agency/help/jobs/'.$task->id.'/accept')->assertSessionHas('status');

        $task->refresh();
        $this->assertSame('agreement_sent', $task->status);
        $envelope = Envelope::query()->findOrFail($task->envelope_id);
        $this->assertSame('task_agreement', $envelope->kind);
        $this->assertSame(1, $envelope->signers()->count());

        // The seller signs; the outbox books the job.
        $envelope->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
        app(HelpBookings::class)->envelopeFinished($envelope);
        $this->assertSame('booked', $task->refresh()->status);

        // The open home is on the listing, hosted by the agency (Sprint 24.3).
        $this->assertTrue(Inspection::query()->withoutGlobalScopes()->where('listing_id', $task->listing_id)->where('starts_at', $task->scheduled_for)->whereNull('cancelled_at')->exists());
        $this->travelTo(Carbon::parse('2027-03-06 11:00', 'Australia/Melbourne'));
        $this->post('/agency/help/jobs/'.$task->id.'/done', ['note' => 'Open home run.', 'groups' => 12, 'feedback' => 'Good interest.'])->assertSessionHas('status');
        $this->assertSame('done', $task->refresh()->status);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'payment_intents'));

        $this->actingAs($this->seller)->post('/get-help/tasks/'.$task->id.'/confirm')->assertSessionHas('status');
        $task->refresh();
        $this->assertSame('confirmed', $task->status);
        $this->assertSame(22000, $task->charged_cents);
        $this->assertSame(3300, $task->fee_cents);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'payment_intents') && $r['application_fee_amount'] === 3300 && $r['amount'] === 22000
            && $r->hasHeader('Stripe-Account', $harbour->storefront?->paymentAccount?->stripe_account_id));
    }

    public function test_a_declined_or_missed_offer_goes_to_the_next_agency_and_then_unmatched(): void
    {
        [$harbour, $hp] = $this->helpAgency($this->seaview, ['host_open_home' => 220]);
        [$bay] = $this->helpAgency($this->seaview, ['host_open_home' => 260], 'Bay Agents');
        $task = $this->book($harbour->id);

        $this->actingAs($hp)->post('/agency/help/jobs/'.$task->id.'/decline', ['reason' => 'Booked out'])->assertSessionHas('status');
        $next = HelpTaskOffer::query()->where('help_task_id', $task->id)->where('agency_id', $bay->id)->firstOrFail();
        $this->assertNotNull($next->offered_at);
        // Harbour can't take it back now.
        $this->post('/agency/help/jobs/'.$task->id.'/accept')->assertSessionHasErrors('job');

        $this->travel(5)->hours();
        $this->artisan('soldly:help:run')->assertSuccessful();
        $this->assertSame('missed', $next->refresh()->response);
        $this->assertSame('unmatched', $task->refresh()->status);
        $this->assertSame(0, $task->charged_cents);
    }

    public function test_an_urgent_job_goes_to_several_agencies_and_the_first_to_accept_wins(): void
    {
        [$harbour, $hp] = $this->helpAgency($this->seaview, ['host_open_home' => 220]);
        [$bay, $bp] = $this->helpAgency($this->seaview, ['host_open_home' => 260], 'Bay Agents');
        $task = $this->book($harbour->id, '2027-03-02T11:00');
        $this->assertTrue($task->urgent);
        $this->assertSame(2, HelpTaskOffer::query()->where('help_task_id', $task->id)->whereNotNull('offered_at')->count());

        $this->actingAs($bp)->post('/agency/help/jobs/'.$task->id.'/accept')->assertSessionHas('status');
        $this->assertSame($bay->id, $task->refresh()->agency_id);
        $this->assertSame(26000, $task->price_cents);
        $this->actingAs($hp)->post('/agency/help/jobs/'.$task->id.'/accept')->assertSessionHasErrors(['job' => 'Another agency took this job first.']);
    }

    public function test_an_urgent_job_must_be_answered_before_it_starts(): void
    {
        [$harbour] = $this->helpAgency($this->seaview, ['host_open_home' => 220]);
        $task = $this->book($harbour->id, '2027-03-01T10:45'); // in 45 minutes
        $this->assertTrue($task->urgent);
        $offer = HelpTaskOffer::query()->where('help_task_id', $task->id)->whereNotNull('offered_at')->firstOrFail();
        // Sprint 24.3: the answer-by time was an hour away, after the job had started.
        $this->assertSame('10:30', $offer->expires_at?->setTimezone('Australia/Melbourne')->format('H:i'));
    }

    public function test_cancelling_late_charges_half_and_an_agency_cancel_refunds(): void
    {
        [$harbour, $hp] = $this->helpAgency($this->seaview, ['host_open_home' => 220]);
        $task = $this->book($harbour->id, '2027-03-02T09:00');
        $this->actingAs($hp)->post('/agency/help/jobs/'.$task->id.'/accept');
        $task->refresh()->forceFill(['status' => 'booked'])->save();

        $this->actingAs($this->seller)->post('/get-help/tasks/'.$task->id.'/cancel', ['reason' => 'Sold it'])->assertSessionHas('status');
        $task->refresh();
        $this->assertSame('cancelled', $task->status);
        $this->assertSame(11000, $task->charged_cents);
        $this->assertSame('voided', Envelope::query()->find($task->envelope_id)?->status);

        // An agency cancelling refunds the seller in full.
        $other = $this->book($harbour->id, '2027-03-10T10:00');
        $this->actingAs($hp)->post('/agency/help/jobs/'.$other->id.'/accept');
        $other->refresh()->forceFill(['status' => 'booked', 'charged_cents' => 22000, 'stripe_payment_intent' => 'pi_9'])->save();
        $this->post('/agency/help/jobs/'.$other->id.'/cancel', ['reason' => 'Agent unwell'])->assertSessionHas('status');
        $other->refresh();
        $this->assertSame('agency', $other->cancelled_by);
        $this->assertSame(22000, $other->refunded_cents);
    }

    public function test_assisted_tasks_need_no_card_and_nsw_sellers_get_the_guide_first(): void
    {
        $nsw = Suburb::factory()->create(['name' => 'Northbay', 'postcode' => '2999', 'state' => 'NSW', 'latitude' => '-33.8000000', 'longitude' => '151.0000000']);
        $this->listing->forceFill(['state' => 'NSW', 'suburb_id' => $nsw->id, 'suburb_name' => 'Northbay', 'postcode' => '2999', 'seller_package_id' => SellerPackage::query()->where('slug', 'assisted')->value('id')])->save();
        [$harbour, $hp] = $this->helpAgency($nsw, ['host_open_home' => 220]);

        $this->actingAs($this->seller)->post('/get-help/tasks', ['task' => 'host_open_home', 'property' => 'listing:'.$this->listing->public_id, 'agency_id' => $harbour->id,
            'scheduled_for' => '2027-03-10T10:00', 'mobile' => '0412345678', 'agree' => true])->assertRedirect();
        $task = HelpTask::query()->latest('id')->firstOrFail();
        $this->assertTrue($task->assisted);
        $this->assertSame('offered', $task->status);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'checkout'));

        $this->actingAs($hp)->post('/agency/help/jobs/'.$task->id.'/accept');
        $task->refresh();
        $this->assertSame('accepted', $task->status);
        $this->assertNotNull($task->agreement_due_at);
        $this->assertNull($task->envelope_id);

        $this->travel(2)->days();
        $this->artisan('soldly:help:run')->assertSuccessful();
        $this->assertSame('agreement_sent', $task->refresh()->status);
        $this->assertSame(1, EnvelopeSigner::query()->where('envelope_id', $task->envelope_id)->count());

        $task->forceFill(['status' => 'done', 'done_at' => now()->subHours(49)])->save();
        $this->artisan('soldly:help:run')->assertSuccessful();
        $task->refresh();
        $this->assertSame('confirmed', $task->status);
        $this->assertSame(0, $task->charged_cents);
    }
}
