<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Authorities\Models\ListingAuthority;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketplace\Models\SellerReport;
use App\Domain\Marketplace\Notifications\VendorWeeklyReport;
use App\Domain\Marketplace\VendorReports;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Pdf\TextReport;
use App\Domain\Vault\Vault;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class VendorReportsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $sam;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-03-01 08:00', 'Australia/Sydney')); // a Monday
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        Storage::fake('local');
        $this->seed(AgencyPlanSeeder::class);
        $this->agency = $this->agency('pro');
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $this->listing = $this->listing($this->agency, $this->sam);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function agency(string $plan): Agency
    {
        $agency = Agency::factory()->create(['name' => ucfirst($plan).' Realty', 'status' => AgencyStatus::Active, 'licence_state' => 'NSW']);
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', $plan)->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);

        return $agency;
    }

    private function listing(Agency $agency, User $agent): Listing
    {
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'seller_id' => null, 'lead_agent_id' => $agent->id, 'state' => 'NSW', 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(20)]);
        $deal = PipelineDeal::query()->create(['agency_id' => $agency->id, 'agent_id' => $agent->id, 'name' => 'Olive', 'address' => '1 Beach Rd', 'source' => 'manual', 'listing_id' => $listing->id]);
        $a = ListingAuthority::query()->create(['agency_id' => $agency->id, 'pipeline_deal_id' => $deal->id, 'agent_id' => $agent->id, 'state' => 'NSW', 'authority_type' => 'exclusive',
            'starts_on' => now()->subDays(20), 'ends_on' => now()->addDays(70), 'commission_percent' => '2.00',
            'owners' => [['name' => 'Olive Owner', 'email' => 'olive@owner.test', 'mobile' => '0412345678'], ['name' => 'Oscar Owner', 'email' => 'oscar@owner.test', 'mobile' => '0412345679']]]);
        $a->forceFill(['status' => 'signed', 'listing_id' => $listing->id, 'signed_at' => now()->subDays(21)])->save();
        DB::table('listing_views')->insert(['listing_id' => $listing->id, 'date' => '2027-02-24', 'views' => 210]);

        return $listing;
    }

    public function test_monday_reports_go_to_every_owner_with_the_agents_note_unless_held_or_not_on_the_plan(): void
    {
        $starter = $this->agency('starter');
        $this->listing($starter, User::factory()->memberOf($starter, AgencyRole::Agent)->create());

        $this->actingAs($this->sam)->get('/agent/listings/'.$this->listing->public_id.'/vendor-report')->assertInertia(fn (AssertableInertia $p) => $p->component('pipeline/vendor-report')
            ->where('included', true)->has('settings.recipients', 2)->where('preview.soldly_views', 210));
        $this->put('/agent/listings/'.$this->listing->public_id.'/vendor-report', ['frequency' => 'weekly', 'recipients' => [['name' => 'Olive Owner', 'email' => 'olive@owner.test'], ['name' => 'Oscar Owner', 'email' => 'oscar@owner.test']],
            'note' => 'Strong weekend: two families are coming back for a second look.'])->assertSessionHas('status');

        $this->assertSame(1, app(VendorReports::class)->sendWeekly(Carbon::parse('2027-03-01 07:50', 'Australia/Sydney')));
        Notification::assertSentTo(new AnonymousNotifiable, VendorWeeklyReport::class, fn (VendorWeeklyReport $n, $c, $to) => $to->routes['mail'] === 'oscar@owner.test'
            && $n->report->agent_note === 'Strong weekend: two families are coming back for a second look.' && $n->report->figures['soldly_views'] === 210);
        Notification::assertSentTimes(VendorWeeklyReport::class, 2);
        $report = SellerReport::query()->where('listing_id', $this->listing->id)->sole();
        $this->assertSame(['olive@owner.test', 'oscar@owner.test'], $report->sent_to);
        // Not twice in a week; the note was used up.
        $this->assertSame(0, app(VendorReports::class)->sendWeekly(Carbon::parse('2027-03-01 09:00', 'Australia/Sydney')));
        $this->assertNull(app(VendorReports::class)->settings($this->listing)->note);

        // Held: next Monday is skipped.
        $this->put('/agent/listings/'.$this->listing->public_id.'/vendor-report', ['frequency' => 'weekly', 'recipients' => [['name' => 'Olive Owner', 'email' => 'olive@owner.test']], 'held' => true]);
        $this->travelTo(Carbon::parse('2027-03-08 07:50', 'Australia/Sydney'));
        $this->assertSame(0, app(VendorReports::class)->sendWeekly());
        $this->travelTo(Carbon::parse('2027-03-15 07:50', 'Australia/Sydney'));
        $this->assertSame(1, app(VendorReports::class)->sendWeekly());
    }

    public function test_agents_send_now_and_draft_a_note_that_they_edit(): void
    {
        $this->app->instance(AiClient::class, (new FakeAiClient)->push('Your home had 210 views on our website this week.'));
        $this->actingAs($this->sam)->postJson('/agent/listings/'.$this->listing->public_id.'/vendor-report/draft')->assertOk()->assertJsonPath('note', 'Your home had 210 views on our website this week.');
        $this->post('/agent/listings/'.$this->listing->public_id.'/vendor-report/send')->assertSessionHas('status');
        Notification::assertSentTimes(VendorWeeklyReport::class, 2);

        $other = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($other)->get('/agent/listings/'.$this->listing->public_id.'/vendor-report')->assertNotFound();
    }

    public function test_the_vendor_page_shows_reports_inspections_offers_and_shared_documents(): void
    {
        app(VendorReports::class)->send($this->listing, Carbon::parse('2027-02-22'), null);
        $doc = app(Vault::class)->store($this->listing, (new TextReport('Contract'))->title('Contract')->line('x')->output(), 'contract.pdf', 'other', null, null, ['title' => 'Contract of sale']);
        $doc->document->forceFill(['sharing' => 'buyers'])->save();
        $private = app(Vault::class)->store($this->listing, (new TextReport('Notes'))->title('Notes')->line('x')->output(), 'notes.pdf', 'other', null, null, ['title' => 'Agent notes']);
        $token = (string) ListingOfferSettings::query()->where('listing_id', $this->listing->id)->value('vendor_token');

        $this->get('/vendor/'.$token)->assertInertia(fn (AssertableInertia $p) => $p->component('vendor/show')->has('reports', 1)->where('reports.0.soldly_views', 210)
            ->has('documents', 1)->where('documents.0.title', 'Contract of sale')->where('offers.count', 0));
        $this->get('/vendor/'.$token.'/documents/'.$doc->document_id)->assertOk();
        $this->get('/vendor/'.$token.'/documents/'.$private->document_id)->assertNotFound();
        $this->get('/vendor/'.str_repeat('a', 40))->assertNotFound();
    }
}
