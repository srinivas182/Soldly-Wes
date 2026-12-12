<?php

namespace Tests\Feature\Agent;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\Models\HelpTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 24.3, from the agent manual: Get Help jobs.
 */
class AgentGetHelpFixesTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->agency = Agency::factory()->create(['name' => 'Northbank Property', 'status' => AgencyStatus::Active, 'licence_state' => 'QLD']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Reid']);
    }

    public function test_agents_add_their_own_licence_and_principals_are_told_when_one_is_missing(): void
    {
        $this->actingAs($this->sam)->get('/agent/brand')->assertOk();
        $profile = AgentProfile::query()->withoutGlobalScopes()->where('user_id', $this->sam->id)->firstOrFail();

        // Without a licence the principal can't switch Sam on, and the page says why.
        $this->actingAs($this->principal)->from('/agency/help')->put("/agency/help/agents/{$profile->id}", ['marketplace' => true])
            ->assertSessionHasErrors(['marketplace' => 'Sam Reid needs a licence number first. They add it under My brand.']);

        $this->actingAs($this->sam)->post('/agent/brand', ['title' => 'Sales agent', 'licence_number' => '4123456', 'licence_state' => 'QLD'])->assertSessionHas('status');
        $this->assertSame('4123456', $profile->refresh()->licence_number);
        $this->get('/agent/brand')->assertInertia(fn (AssertableInertia $p) => $p->where('profile.licence_number', '4123456')
            ->where('signature', fn ($html) => str_contains((string) $html, 'Licence 4123456')));

        $this->actingAs($this->principal)->put("/agency/help/agents/{$profile->id}", ['marketplace' => true])->assertSessionHas('status');
        $this->assertTrue($profile->refresh()->marketplace);
    }

    public function test_a_radius_needs_an_office_suburb(): void
    {
        $days = array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], null);
        $this->actingAs($this->principal)->from('/agency/help')->put('/agency/help/settings', ['radius_km' => 30, 'availability' => $days, 'active' => false])
            ->assertSessionHasErrors(['base_suburb_id' => 'Choose your office suburb, so we know where the radius starts.']);
    }

    public function test_job_times_show_in_the_propertys_time_zone_and_each_side_has_its_own_wording(): void
    {
        $task = new HelpTask;
        $task->forceFill(['state' => 'QLD', 'status' => 'agreement_sent', 'scheduled_for' => Carbon::parse('2027-03-06 10:00', 'Australia/Brisbane')->utc()]);

        $this->assertSame('Sat 6 Mar, 10:00am', $task->when());
        $this->assertSame('Waiting for you to sign the task agreement', $task->statusLabel());
        $this->assertSame('Waiting for the seller to sign the task agreement', $task->statusLabel('agency'));
    }

    public function test_a_seller_on_an_agencys_storefront_is_pointed_to_that_agency(): void
    {
        $seller = User::factory()->create();
        $suburb = Suburb::factory()->create(['name' => 'Seaview', 'state' => 'QLD']);
        Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => $seller->id, 'suburb_id' => $suburb->id, 'status' => ListingStatus::Active]);

        $this->actingAs($seller)->get('/get-help')->assertInertia(fn (AssertableInertia $p) => $p->where('properties', [])
            ->where('agency_listings.0.agency', 'Northbank Property'));
    }
}
