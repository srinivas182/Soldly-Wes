<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Checklist\ChecklistRegistry;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Models\User;
use App\Support\Leave;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 23.3: principals add or change their ABN (AO-06), payment steps to SoldSolo's own demo
 * pages redirect normally (AO-07), and the demo agency's data is consistent (AO-08).
 */
class AgencyAbnAndDemoFixesTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->agency = Agency::factory()->create(['status' => AgencyStatus::Active, 'abn' => null, 'legal_name' => null, 'gst_registered' => false]);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
    }

    public function test_a_principal_adds_an_abn_that_soldsolo_checks_by_hand_without_abn_lookup(): void
    {
        config(['services.abr.guid' => null]);
        $this->actingAs($this->principal)->get('/agency/setup')->assertInertia(fn (AssertableInertia $p) => $p->where('agency.abn_lookup', false));

        $this->from('/agency/setup')->put('/agency/setup/abn', ['abn' => '51 824 753 557', 'legal_name' => 'Harbour Pty Ltd'])
            ->assertSessionHasErrors(['abn' => 'That ABN is not valid. Check the 11 digits.']);
        $this->from('/agency/setup')->put('/agency/setup/abn', ['abn' => '51824753556', 'legal_name' => ''])
            ->assertSessionHasErrors('legal_name');
        $this->from('/agency/setup')->put('/agency/setup/abn', ['abn' => '51824753556', 'legal_name' => 'Harbour Pty Ltd', 'gst_registered' => true])
            ->assertRedirect('/agency/setup')->assertSessionHas('status', 'abn-saved');

        $this->agency->refresh();
        $this->assertSame('51 824 753 556', $this->agency->abn);
        $this->assertSame('Harbour Pty Ltd', $this->agency->legal_name);
        $this->assertTrue($this->agency->gst_registered);
        $this->assertNull($this->agency->abn_verified_at);
    }

    public function test_abn_lookup_fills_the_legal_name_and_gst_and_refuses_a_cancelled_abn(): void
    {
        config(['services.abr.guid' => 'test-guid']);
        Http::fakeSequence('abr.business.gov.au/*')
            ->push('c({"Abn":"51824753556","AbnStatus":"Cancelled","EntityName":"Old Co","Gst":null,"Message":""})')
            ->push('c({"Abn":"51824753556","AbnStatus":"Active","EntityName":"Harbour Realty Pty Ltd","Gst":"2015-07-01","Message":"","BusinessName":[]})');

        $this->actingAs($this->principal)->from('/agency/setup')->put('/agency/setup/abn', ['abn' => '51824753556'])
            ->assertSessionHasErrors(['abn' => 'That ABN is cancelled on the Australian Business Register.']);
        cache()->flush();
        $this->from('/agency/setup')->put('/agency/setup/abn', ['abn' => '51824753556', 'legal_name' => 'Ignored'])->assertSessionHas('status', 'abn-checked');

        $this->agency->refresh();
        $this->assertSame('Harbour Realty Pty Ltd', $this->agency->legal_name);
        $this->assertTrue($this->agency->gst_registered);
        $this->assertNotNull($this->agency->abn_verified_at);
    }

    public function test_agents_cannot_change_the_abn(): void
    {
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->put('/agency/setup/abn', ['abn' => '51824753556', 'legal_name' => 'X'])->assertForbidden();
    }

    public function test_demo_payment_pages_redirect_normally_and_real_ones_leave_the_app(): void
    {
        config(['app.url' => 'https://soldsolo.test']);
        $this->assertSame(302, Leave::to('https://soldsolo.test/demo/messages')->getStatusCode());

        request()->headers->set('X-Inertia', 'true');
        $this->assertSame(409, Leave::to('https://connect.stripe.com/setup/s/abc')->getStatusCode());
        $this->assertSame(409, Leave::to('https://soldsolo.test/agency/billing')->getStatusCode(), 'only demo pages');
        $this->assertSame(409, Leave::to('https://evil.test/demo/messages')->getStatusCode(), 'only our own host');
    }

    public function test_the_checklist_asks_for_a_card_only_when_there_is_a_subscription(): void
    {
        $this->seed(AgencyPlanSeeder::class);
        $checklists = app(ChecklistRegistry::class);
        $this->assertNotContains('subscription', array_column($checklists->evaluate('agency_onboarding', $this->agency)['steps'], 'key'));

        AgencySubscription::query()->create(['agency_id' => $this->agency->id, 'agency_plan_id' => AgencyPlan::query()->firstOrFail()->id, 'interval' => 'month',
            'status' => SubscriptionStatus::Trialing, 'trial_ends_at' => now()->addDays(14)]);
        $step = collect($checklists->evaluate('agency_onboarding', $this->agency->refresh())['steps'])->firstWhere('key', 'subscription');
        $this->assertNotNull($step);
        $this->assertFalse($step['complete']);
    }

    public function test_the_demo_agency_has_a_trial_and_its_live_portals_are_connected(): void
    {
        $this->seed(DemoSeeder::class);
        $northbank = Agency::query()->where('slug', 'northbank-property')->firstOrFail();

        $this->assertSame(SubscriptionStatus::Trialing, $northbank->subscription?->status);
        $live = ListingPortalState::query()->where('status', PortalListingStatus::Live->value)->pluck('portal_id')->unique();
        $connected = AgencyPortalAccount::acrossAgencies()->where('agency_id', $northbank->id)->where('status', 'connected')->pluck('portal_id');
        $this->assertNotEmpty($live);
        $this->assertEmpty($live->diff($connected), 'every portal shown live is connected');
    }
}
