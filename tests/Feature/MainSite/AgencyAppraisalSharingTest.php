<?php

namespace Tests\Feature\MainSite;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Notifications\AppraisalToClaim;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 29.6: how an agency shares appraisal requests sent to the agency, not a named agent. */
class AgencyAppraisalSharingTest extends TestCase
{
    use RefreshDatabase;

    private const MAIN = 'http://localhost';

    private Agency $agency;

    private User $principal;

    private User $sam;

    private User $aisha;

    private User $tom;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Notification::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $this->aisha = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Aisha Agent']);
        $this->tom = User::factory()->memberOf($this->agency, AgencyRole::Assistant)->create(['name' => 'Tom Assistant']);
        AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'slug' => 'sam', 'show_on_storefront' => true]);
    }

    private function askTheAgency(): PipelineDeal
    {
        $this->post(self::MAIN.'/appraisal', ['agency' => 'harbour', 'name' => 'Kate Wilson', 'email' => 'kate@example.com', 'address' => '7 Elm Court', 'suburb' => 'Manly NSW 2095', 'consent' => '1'])
            ->assertRedirect('/appraisal/sent');

        return PipelineDeal::query()->sole();
    }

    private function share(string $mode, ?int $agentId = null): void
    {
        $this->actingAs($this->principal)->put(self::MAIN.'/agency/team/routing/appraisals', ['mode' => $mode, 'agent_id' => $agentId])->assertSessionHasNoErrors();
        auth()->logout();
    }

    public function test_by_default_the_agencys_lead_rules_place_it(): void
    {
        $this->actingAs($this->principal)->get(self::MAIN.'/agency/team/routing')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('appraisal_sharing.mode', 'rules')->has('appraisal_sharing.options', 3));
        auth()->logout();

        $deal = $this->askTheAgency();
        $this->assertNotNull($deal->agent_id);
        $this->assertNull($deal->claim_until);
    }

    public function test_a_named_agent_always_gets_them(): void
    {
        $this->share('named', $this->aisha->id);

        $deal = $this->askTheAgency();
        $this->assertSame($this->aisha->id, $deal->agent_id);
        $this->assertSame('Asked for by name', LeadAssignment::query()->where('lead_id', $deal->id)->value('rule'));
    }

    public function test_first_to_claim_tells_every_agent_and_the_first_claim_wins(): void
    {
        $this->share('claim');

        $deal = $this->askTheAgency();
        $this->assertNull($deal->agent_id);
        $this->assertNotNull($deal->claim_until);
        Notification::assertSentTo([$this->principal, $this->sam, $this->aisha], AppraisalToClaim::class);
        Notification::assertNotSentTo($this->tom, AppraisalToClaim::class);

        $this->actingAs($this->aisha)->get(self::MAIN.'/agent/appraisal-requests')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('toClaim', 1)->where('toClaim.0.suburb', 'Manly NSW 2095')->where('toClaim.0.agency', 'Harbour Realty'));

        $this->actingAs($this->aisha)->post(self::MAIN."/agent/appraisal-requests/claim/{$deal->id}")->assertSessionHas('status', 'appraisal-claimed');
        $this->actingAs($this->sam)->post(self::MAIN."/agent/appraisal-requests/claim/{$deal->id}")->assertSessionHas('status', 'appraisal-taken');
        $this->actingAs($this->tom)->post(self::MAIN."/agent/appraisal-requests/claim/{$deal->id}")->assertForbidden();

        $deal->refresh();
        $this->assertSame($this->aisha->id, $deal->agent_id);
        $this->assertNull($deal->claim_until);
        $this->actingAs($this->sam)->get(self::MAIN.'/agent/appraisal-requests')->assertInertia(fn (AssertableInertia $page) => $page->has('toClaim', 0));
    }

    public function test_if_nobody_claims_in_time_the_lead_rules_place_it(): void
    {
        $this->share('claim');
        $deal = $this->askTheAgency();

        $this->travelTo($deal->claim_until->copy()->addMinute());
        $this->artisan('soldly:appraisal-matches:tick')->expectsOutputToContain('Unclaimed requests placed: 1')->assertSuccessful();

        $deal->refresh();
        $this->assertNotNull($deal->agent_id);
        $this->assertNull($deal->claim_until);
    }

    public function test_only_people_who_manage_the_team_change_it_and_a_named_agent_must_be_chosen(): void
    {
        $this->actingAs($this->sam)->put(self::MAIN.'/agency/team/routing/appraisals', ['mode' => 'claim'])->assertForbidden();
        $this->actingAs($this->principal)->put(self::MAIN.'/agency/team/routing/appraisals', ['mode' => 'named'])->assertSessionHasErrors('agent_id');
        $outsider = User::factory()->create();
        $this->actingAs($this->principal)->put(self::MAIN.'/agency/team/routing/appraisals', ['mode' => 'named', 'agent_id' => $outsider->id])->assertSessionHasErrors('agent_id');
        $this->assertSame('rules', $this->agency->refresh()->appraisal_sharing);
    }
}
