<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\Office;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Audit\AuditLog;
use App\Domain\Shared\Checklist\ChecklistRegistry;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 48.23: an agency adds its offices; found while making the Wes demo guide (20 Dec 2026). */
class OfficesTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private Suburb $geelong;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AgencyPlanSeeder::class);
        $this->agency = Agency::factory()->create();
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        app(AgencyBilling::class)->startTrial($this->agency, AgencyPlan::query()->where('slug', 'pro')->firstOrFail(), BillingInterval::Month);
        AgencyPlan::query()->where('slug', 'pro')->update(['max_offices' => 2]);
        $this->geelong = Suburb::factory()->create(['name' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220']);
    }

    /** @return array<string, mixed> */
    private function office(string $name, string $street = '112 Moorabool Street'): array
    {
        return ['name' => $name, 'street_address' => $street, 'suburb_id' => $this->geelong->id, 'phone' => '03 5222 1234', 'email' => 'Hello@Coastal.test'];
    }

    public function test_the_first_office_is_the_head_office_and_the_checklist_step_is_done(): void
    {
        $step = fn () => collect(app(ChecklistRegistry::class)->evaluate('agency_onboarding', $this->agency->fresh())['steps'])->firstWhere('key', 'office');
        $this->assertFalse($step()['complete']);
        $this->assertSame('/agency/setup#offices', $step()['actionUrl']);

        $this->actingAs($this->principal)->post('/agency/offices', $this->office('Head office'))
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Office added. It is your head office.');
        $this->actingAs($this->principal)->post('/agency/offices', $this->office('Ocean Grove', '64 The Terrace'))->assertSessionHasNoErrors();

        $offices = Office::query()->withoutGlobalScopes()->where('agency_id', $this->agency->id)->orderBy('id')->get();
        $this->assertSame([true, false], $offices->pluck('is_head_office')->all());
        $this->assertSame('hello@coastal.test', $offices[0]->email);
        $this->assertTrue($step()['complete']);
        $this->assertTrue(AuditLog::query()->where('event', 'agency.office_added')->count() === 2);

        $this->actingAs($this->principal)->get('/agency/setup')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('officeLimit', 2)
            ->has('offices', 2)
            ->where('offices.0.name', 'Head office')
            ->where('offices.0.suburb.label', $this->geelong->label())
            ->where('offices.1.is_head_office', false));
    }

    public function test_the_plan_limits_the_number_of_offices(): void
    {
        $this->actingAs($this->principal)->post('/agency/offices', $this->office('One'))->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->post('/agency/offices', $this->office('Two'))->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->post('/agency/offices', $this->office('Three'))
            ->assertSessionHasErrors(['name' => 'Your Pro plan includes 2 offices. Move to a bigger plan in Billing for more.']);
        $this->assertSame(2, $this->agency->offices()->count());
    }

    public function test_changing_moving_the_head_office_and_removing(): void
    {
        $this->actingAs($this->principal)->post('/agency/offices', $this->office('Head office'));
        $this->actingAs($this->principal)->post('/agency/offices', $this->office('Ocean Grove'));
        [$head, $grove] = Office::query()->withoutGlobalScopes()->where('agency_id', $this->agency->id)->orderBy('id')->get()->all();

        $this->actingAs($this->principal)->put("/agency/offices/{$grove->id}", ['name' => 'Ocean Grove office'] + $this->office('x', '64 The Terrace'))->assertSessionHasNoErrors();
        $this->assertSame('Ocean Grove office', $grove->fresh()->name);
        $this->assertSame('64 The Terrace', $grove->fresh()->street_address);

        // The head office can't go while there are others.
        $this->actingAs($this->principal)->delete("/agency/offices/{$head->id}")->assertSessionHasErrors(['office' => 'Make another office the head office before removing this one.']);
        $this->actingAs($this->principal)->post("/agency/offices/{$grove->id}/head")->assertSessionHas('status', 'Ocean Grove office is now your head office.');
        $this->assertFalse($head->fresh()->is_head_office);
        $this->assertTrue($grove->fresh()->is_head_office);
        $this->actingAs($this->principal)->delete("/agency/offices/{$head->id}")->assertSessionHasNoErrors();
        $this->assertNull($head->fresh());
    }

    public function test_bad_input_other_agencies_and_agents_are_refused(): void
    {
        $this->actingAs($this->principal)->post('/agency/offices', ['name' => '', 'street_address' => '', 'phone' => 'call me'])
            ->assertSessionHasErrors(['name', 'street_address', 'suburb_id' => 'Choose the suburb.', 'phone' => 'Enter a phone number, for example 03 5222 1234.']);

        $other = Agency::factory()->create();
        $theirs = $other->offices()->create(['name' => 'Theirs', 'is_head_office' => true]);
        $this->actingAs($this->principal)->put("/agency/offices/{$theirs->id}", $this->office('Mine now'))->assertNotFound();
        $this->actingAs($this->principal)->delete("/agency/offices/{$theirs->id}")->assertNotFound();
        $this->assertSame('Theirs', $theirs->fresh()->name);

        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->post('/agency/offices', $this->office('Agent office'))->assertForbidden();
        $this->assertSame(0, $this->agency->offices()->count());
    }

    public function test_suburb_suggestions_for_the_office_form(): void
    {
        $this->actingAs($this->principal)->getJson('/agency/offices/suburbs?q=Geel')->assertOk()
            ->assertJsonPath('data.0.id', $this->geelong->id)->assertJsonPath('data.0.label', $this->geelong->label());
    }
}
