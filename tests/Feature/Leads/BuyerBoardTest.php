<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Models\Contact;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Leads\BuyerStages;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 50.5: the buyer board moves itself from what happens, and agents can move cards too. */
class BuyerBoardTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $sam;

    private Listing $home;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->agency = Agency::factory()->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam']);
        $this->home = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->sam->id, 'status' => ListingStatus::Active]);
    }

    private function buyer(string $name, array $meta = []): Enquiry
    {
        $contact = Contact::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'name' => $name, 'email' => Str::slug($name).'@buyer.test', 'kind' => 'buyer', 'source' => 'storefront']);

        return Enquiry::query()->create(['listing_id' => $this->home->id, 'agency_id' => $this->agency->id, 'assigned_to' => $this->sam->id, 'source' => 'storefront', 'status' => 'new',
            'name' => $name, 'email' => $contact->email, 'received_at' => now(), 'meta' => ['contact_id' => $contact->id, ...$meta]]);
    }

    private function offer(Enquiry $e, string $status): void
    {
        Offer::query()->forceCreate(['token' => Str::random(32), 'listing_id' => $this->home->id, 'agency_id' => $this->agency->id, 'contact_id' => (int) $e->meta['contact_id'],
            'status' => $status, 'awaiting' => 'seller', 'source' => 'web']);
    }

    public function test_buyers_move_themselves_from_replies_inspections_and_offers(): void
    {
        $new = $this->buyer('Nina New');
        $replied = $this->buyer('Ron Replied');
        $replied->forceFill(['first_replied_at' => now()])->save();
        $came = $this->buyer('Ivy Inspected', ['stage' => 'attended']);
        $offered = $this->buyer('Oscar Offer');
        $this->offer($offered, 'submitted');
        $bought = $this->buyer('Bea Bought');
        $this->offer($bought, 'accepted');

        $stages = app(BuyerStages::class)->forEnquiries(Enquiry::query()->get());
        $this->assertSame(['new', 'contacted', 'inspected', 'offer', 'bought'], [$stages[$new->id], $stages[$replied->id], $stages[$came->id], $stages[$offered->id], $stages[$bought->id]]);

        $this->actingAs($this->sam)->get('http://localhost/agent/buyer-leads?view=board')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('leads/buyer-leads')->has('results.rows', 5)->where('buyerStages.offer', 'Offer made'));
    }

    public function test_agents_move_cards_forward_never_backwards_and_can_mark_lost(): void
    {
        $nina = $this->buyer('Nina New');
        $ivy = $this->buyer('Ivy Inspected', ['stage' => 'attended']);

        $this->actingAs($this->sam)->post("http://localhost/agent/buyer-leads/{$nina->id}/stage", ['stage' => 'inspected'])->assertSessionHas('status', 'Nina New moved to Inspected.');
        $this->actingAs($this->sam)->post("http://localhost/agent/buyer-leads/{$ivy->id}/stage", ['stage' => 'new']); // what happened wins
        $this->actingAs($this->sam)->post("http://localhost/agent/buyer-leads/{$ivy->id}/stage", ['stage' => 'nope'])->assertSessionHasErrors('stage');

        $stages = app(BuyerStages::class)->forEnquiries(Enquiry::query()->get());
        $this->assertSame(['inspected', 'inspected'], [$stages[$nina->id], $stages[$ivy->id]]);

        $this->actingAs($this->sam)->post("http://localhost/agent/buyer-leads/{$ivy->id}/stage", ['stage' => 'lost']);
        $this->assertSame('lost', app(BuyerStages::class)->stage($ivy->fresh()));
    }

    public function test_a_buyer_on_someone_elses_listing_cannot_be_moved(): void
    {
        $aisha = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $nina = $this->buyer('Nina New');

        $this->actingAs($aisha)->post("http://localhost/agent/buyer-leads/{$nina->id}/stage", ['stage' => 'contacted'])->assertNotFound();
        $this->assertSame('new', app(BuyerStages::class)->stage($nina->fresh()));
    }
}
