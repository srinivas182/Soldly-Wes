<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Proposals\Notifications\ProposalForOwner;
use App\Domain\Proposals\Notifications\ProposalNews;
use App\Domain\Proposals\Proposals;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ProposalsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $sam;

    private Suburb $seaview;

    private PipelineDeal $deal;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active, 'licence_state' => 'VIC']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC']);
        $this->deal = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Olive Owner', 'address' => '1 Beach Rd, Seaview',
            'suburb_id' => $this->seaview->id, 'property_type' => 'house', 'source' => 'manual', 'stage' => 'appraised', 'expected_price' => 1000000]);
    }

    public function test_victorian_rules_are_checked_before_a_proposal_goes_and_sending_moves_the_prospect(): void
    {
        Listing::factory()->create(['agency_id' => null, 'state' => 'VIC', 'suburb_id' => $this->seaview->id, 'property_type' => 'house', 'status' => ListingStatus::Sold,
            'sold_price' => 990000, 'sold_price_disclosed' => true, 'sold_at' => now()->subMonths(2)]);

        $this->actingAs($this->sam)->post('/agent/pipeline/'.$this->deal->id.'/proposals')->assertRedirect();
        $proposal = Proposal::query()->sole();
        $this->assertSame(950000, $proposal->price_low);
        $this->get('/agent/proposals/'.$proposal->id)->assertInertia(fn (AssertableInertia $p) => $p->component('pipeline/proposal')
            ->has('suggestions', 1)->where('suggestions.0.price', 990000)
            ->where('problems', fn ($x) => collect($x)->contains(fn ($m) => str_contains($m, 'email')) && collect($x)->contains(fn ($m) => str_contains($m, 'three most comparable'))));
        $this->post('/agent/proposals/'.$proposal->id.'/send')->assertSessionHasErrors('proposal');

        $comps = [['address' => '3 Beach Rd', 'price' => 990000, 'sold' => '2027-01-10'], ['address' => '9 Shell St', 'price' => 1020000, 'sold' => '2026-12-01'], ['address' => '2 Kelp Ave', 'price' => 960000, 'sold' => '2026-11-20']];
        $this->put('/agent/proposals/'.$proposal->id, ['method_of_sale' => 'auction', 'price_low' => 950000, 'price_high' => 1100000, 'comparables' => $comps,
            'marketing' => [['item' => 'Photography', 'cost' => 450]], 'commission_percent' => 2])->assertSessionHas('status');
        $this->assertContains('In Victoria the price range can be at most 10% (for example $500,000 to $550,000).', app(Proposals::class)->problems($proposal->refresh()));
        $this->put('/agent/proposals/'.$proposal->id, ['method_of_sale' => 'auction', 'price_low' => 1000000, 'price_high' => 1100000, 'comparables' => $comps,
            'marketing' => [['item' => 'Photography', 'cost' => 450]], 'commission_percent' => 2]);
        $this->deal->forceFill(['email' => 'olive@owner.test'])->save();

        $this->post('/agent/proposals/'.$proposal->id.'/send')->assertSessionHas('status');
        Notification::assertSentTo(new AnonymousNotifiable, ProposalForOwner::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'olive@owner.test');
        $this->assertSame('proposal_sent', $this->deal->refresh()->stage);
        $this->assertSame('2.00', $this->deal->commission_percent);
        $this->get('/agent/proposals/'.$proposal->id.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_the_owner_reads_asks_and_accepts_and_the_agent_sees_it(): void
    {
        $this->deal->forceFill(['email' => 'olive@owner.test'])->save();
        $this->actingAs($this->sam)->post('/agent/pipeline/'.$this->deal->id.'/proposals');
        $proposal = Proposal::query()->sole();
        $token = Crypt::decryptString($proposal->token_encrypted);
        auth()->logout();
        $this->get('/proposals/'.$token)->assertNotFound(); // still a draft

        $proposal->forceFill(['commission_percent' => '2.00', 'comparables' => [['address' => 'a', 'price' => 1, 'sold' => '2027-01-01', 'source' => 'Agent'], ['address' => 'b', 'price' => 1, 'sold' => '2027-01-01', 'source' => 'Agent'], ['address' => 'c', 'price' => 1, 'sold' => '2027-01-01', 'source' => 'Agent']], 'price_high' => 1000000, 'price_low' => 950000])->save();
        app(Proposals::class)->send($proposal, $this->sam);

        $this->get('/proposals/'.$token)->assertInertia(fn (AssertableInertia $p) => $p->component('proposal/show')->where('proposal.agent.name', 'Sam Agent')->where('proposal.commission', 2000000));
        $this->postJson('/proposals/'.$token.'/views', ['section' => 'open', 'device' => 'phone'])->assertNoContent();
        $this->postJson('/proposals/'.$token.'/views', ['section' => 'fees', 'seconds' => 95, 'device' => 'phone'])->assertNoContent();
        $proposal->refresh();
        $this->assertNotNull($proposal->first_viewed_at);
        $this->assertSame(1, $proposal->view_count);
        Notification::assertSentTo($this->sam, ProposalNews::class, fn (ProposalNews $n) => $n->what === 'opened');

        $this->post('/proposals/'.$token.'/question', ['question' => 'Can we start in April?'])->assertSessionHas('status', 'proposal-question');
        $this->post('/proposals/'.$token.'/accept', ['name' => 'Olive Owner'])->assertSessionHasErrors('agree');
        $this->post('/proposals/'.$token.'/accept', ['name' => 'Olive Owner', 'agree' => true])->assertSessionHas('status', 'proposal-accepted');
        $this->assertSame('accepted', $proposal->refresh()->status);
        Notification::assertSentTo($this->sam, ProposalNews::class, fn (ProposalNews $n) => $n->what === 'accepted');
        $this->get('/proposals/'.$token.'/pdf')->assertOk();

        $this->actingAs($this->sam)->get('/agent/proposals/'.$proposal->id)->assertInertia(fn (AssertableInertia $p) => $p->where('proposal.sections_read', fn ($s) => collect($s)->firstWhere('label', 'Commission and fees')['seconds'] === 95));
        $this->get('/agent/pipeline/'.$this->deal->id)->assertInertia(fn (AssertableInertia $p) => $p->where('proposals.0.status', 'accepted')
            ->where('activities', fn ($a) => collect($a)->contains(fn ($x) => str_contains($x['body'], 'Can we start in April?'))));
    }

    public function test_principals_set_the_template_new_proposals_start_from(): void
    {
        $this->actingAs($this->principal)->get('/agency/proposal-template')->assertInertia(fn (AssertableInertia $p) => $p->component('pipeline/proposal-template'));
        $this->put('/agency/proposal-template', ['intro' => 'Hi from Harbour', 'method_of_sale' => 'auction', 'marketing' => [['item' => 'Video', 'cost' => 900]], 'commission_percent' => 1.9])
            ->assertSessionHas('status');
        $this->actingAs($this->sam)->post('/agent/pipeline/'.$this->deal->id.'/proposals');
        $proposal = Proposal::query()->sole();
        $this->assertSame('Hi from Harbour', $proposal->intro);
        $this->assertSame([['item' => 'Video', 'cost_cents' => 90000]], $proposal->marketing);
        $this->assertSame('1.90', $proposal->commission_percent);
        $this->get('/agency/proposal-template')->assertForbidden();
    }
}
