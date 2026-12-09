<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\Models\Appraisal;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Notifications\AppraisalBooked;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\Outbox;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PipelineTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $sam;

    private User $tia;

    private Suburb $seaview;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-03-01 10:00', 'Australia/Melbourne'));
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active, 'licence_state' => 'VIC']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $this->tia = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Tia Agent']);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_an_agent_works_a_prospect_from_lead_to_appraised_with_a_weighted_forecast(): void
    {
        $this->actingAs($this->sam)->post('/agent/pipeline', ['name' => 'Olive Owner', 'email' => 'olive@owner.test', 'address' => '1 Beach Rd, Seaview', 'suburb_id' => $this->seaview->id,
            'property_type' => 'house'])->assertRedirect();
        $deal = PipelineDeal::query()->sole();
        $this->assertSame($this->sam->id, $deal->agent_id);

        $this->put('/agent/pipeline/'.$deal->id, ['name' => 'Olive Owner', 'email' => 'olive@owner.test', 'expected_price' => 1000000, 'commission_percent' => 2,
            'next_action' => 'Call about the appraisal', 'next_action_at' => '2027-03-01T09:00'])->assertSessionHas('status');
        // The next step is overdue: it shows on the agent's day.
        $this->get('/agent')->assertInertia(fn (AssertableInertia $p) => $p->where('actions', fn ($a) => collect($a)->contains(fn ($x) => str_starts_with($x['key'], 'deal-due-'))));

        $this->post('/agent/pipeline/'.$deal->id.'/activities', ['kind' => 'call', 'body' => 'Keen to sell in spring'])->assertRedirect();
        $this->post('/agent/pipeline/'.$deal->id.'/appraisals', ['starts_at' => '2027-03-03T10:00', 'location' => '1 Beach Rd, Seaview'])->assertSessionHas('status');
        $this->assertSame('appraisal_booked', $deal->refresh()->stage);
        Notification::assertSentTo(new AnonymousNotifiable, AppraisalBooked::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'olive@owner.test');

        $this->travel(1)->days();
        $this->artisan('soldly:appraisals:remind')->expectsOutput('1 reminders sent.');

        $visit = Appraisal::query()->sole();
        $this->post('/agent/pipeline/'.$deal->id.'/appraisals/'.$visit->id, ['outcome' => 'Renovated kitchen, strong interest likely', 'done' => [0, 1], 'price' => 1100000])->assertSessionHas('status');
        $deal->refresh();
        $this->assertSame('appraised', $deal->stage);
        $this->assertSame(1100000, $deal->expected_price);

        // $1.1m at 2% is $22,000; appraised counts for 20%: $4,400.
        $this->get('/agent/pipeline')->assertInertia(fn (AssertableInertia $p) => $p->component('pipeline/index')->has('deals', 1)->where('forecast.weighted', 440000));
        $this->get('/agent/pipeline/'.$deal->id)->assertInertia(fn (AssertableInertia $p) => $p->component('pipeline/deal')->has('activities', 6)->where('appraisals.0.done', true));

        // Two days after the appraisal, the agent is nudged to send a proposal.
        $this->travel(3)->days();
        $this->get('/agent')->assertInertia(fn (AssertableInertia $p) => $p->where('actions', fn ($a) => collect($a)->contains(fn ($x) => $x['key'] === 'deal-proposal-'.$deal->id)));
    }

    public function test_losing_needs_a_reason_and_a_linked_listing_moves_the_prospect_to_settled(): void
    {
        $deal = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Olive', 'address' => '1 Beach Rd', 'source' => 'manual', 'stage' => 'authority_signed']);
        $this->actingAs($this->sam)->post('/agent/pipeline/'.$deal->id.'/stage', ['stage' => 'lost'])->assertSessionHasErrors('lost_reason');

        $listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => null, 'lead_agent_id' => $this->sam->id, 'state' => 'VIC', 'status' => ListingStatus::Draft]);
        $deal->forceFill(['listing_id' => $listing->id])->save();
        $listing->forceFill(['status' => ListingStatus::Active, 'listed_at' => now()])->save();
        $this->artisan('soldly:outbox:dispatch');
        $this->assertSame('listed', $deal->refresh()->stage);
        $listing->forceFill(['status' => ListingStatus::Sold, 'sold_at' => now()])->save();
        $this->artisan('soldly:outbox:dispatch');
        $this->assertSame('sold', $deal->refresh()->stage);
        app(Outbox::class)->record('sale', 1, 'sale.settled', ['listing_id' => $listing->id], $this->agency->id);
        $this->artisan('soldly:outbox:dispatch');
        $this->assertSame('settled', $deal->refresh()->stage);

        $this->get('/agent/listings')->assertInertia(fn (AssertableInertia $p) => $p->component('pipeline/listings')->has('listings', 1));
        $this->actingAs($this->tia)->get('/agent/listings')->assertInertia(fn (AssertableInertia $p) => $p->has('listings', 0));
    }

    public function test_agents_see_their_own_prospects_and_principals_see_and_hand_on_the_agencys(): void
    {
        $sams = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Olive', 'address' => '1 Beach Rd', 'source' => 'manual']);
        PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->tia->id, 'name' => 'Ned', 'address' => '2 Hill St', 'source' => 'manual']);

        $this->actingAs($this->tia)->get('/agent/pipeline/'.$sams->id)->assertNotFound();
        $this->get('/agent/pipeline')->assertInertia(fn (AssertableInertia $p) => $p->has('deals', 1)->where('deals.0.name', 'Ned'));

        $this->actingAs($this->principal)->get('/agency/pipeline')->assertInertia(fn (AssertableInertia $p) => $p->has('deals', 2)->has('agents', 3));
        $this->get('/agency/pipeline?agent='.$this->tia->id)->assertInertia(fn (AssertableInertia $p) => $p->has('deals', 1));
        $this->put('/agency/pipeline/'.$sams->id, ['name' => 'Olive', 'agent_id' => $this->tia->id])->assertSessionHas('status');
        $this->assertSame($this->tia->id, $sams->refresh()->agent_id);
        $this->get('/agency/listings')->assertInertia(fn (AssertableInertia $p) => $p->component('pipeline/listings')->where('area', 'agency'));

        // An agent can't hand their prospect to someone else.
        $this->actingAs($this->tia)->put('/agent/pipeline/'.$sams->id, ['name' => 'Olive', 'agent_id' => $this->sam->id])->assertSessionHas('status');
        $this->assertSame($this->tia->id, $sams->refresh()->agent_id);
    }
}
