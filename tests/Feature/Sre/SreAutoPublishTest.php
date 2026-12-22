<?php

namespace Tests\Feature\Sre;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\PackageRules;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 38.1: socialrealestate.ai auto-publish is on for new agencies and one click for the rest. */
class SreAutoPublishTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AgencyPlanSeeder::class);
        Notification::fake();
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return [
            'plan' => 'pro', 'interval' => 'month', 'agency_name' => 'Harbour Realty', 'abn' => '51 824 753 556',
            'legal_name' => 'Harbour Realty Pty Ltd', 'gst_registered' => true, 'licence_number' => 'abc-12345',
            'licence_state' => 'NSW', 'phone' => '02 9000 1234', 'terms' => true, 'name' => 'Pat Principal',
            'email' => 'pat@harbour.test', 'password' => 'a-long-Passw0rd!', 'password_confirmation' => 'a-long-Passw0rd!', 'email_code' => '123456',
            ...$overrides,
        ];
    }

    private function joined(): Agency
    {
        return Agency::query()->where('name', 'Harbour Realty')->firstOrFail();
    }

    public function test_a_new_agency_auto_publishes_to_socialrealestate_ai(): void
    {
        $this->post('http://localhost/agencies/join', $this->form())->assertRedirect(route('agencies.join.thanks'));

        $this->assertTrue($this->joined()->sre_feed);
        $this->assertDatabaseHas('audit_logs', ['event' => 'subscription.sre_feed_on']);
    }

    public function test_unticking_the_box_leaves_it_off(): void
    {
        $this->post('http://localhost/agencies/join', $this->form(['sre_feed' => false]))->assertRedirect(route('agencies.join.thanks'));

        $this->assertFalse($this->joined()->sre_feed);
    }

    public function test_sign_up_never_adds_a_charge(): void
    {
        AgencyPlan::query()->where('slug', 'pro')->update(['sre_feed_monthly_cents' => 2000]);

        $this->post('http://localhost/agencies/join', $this->form())->assertRedirect(route('agencies.join.thanks'));

        $this->assertFalse($this->joined()->sre_feed);
    }

    public function test_existing_agencies_get_a_one_click_card(): void
    {
        $this->post('http://localhost/agencies/join', $this->form(['sre_feed' => false]));
        $agency = $this->joined();
        $principal = User::query()->where('email', 'pat@harbour.test')->firstOrFail();
        $principal->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($principal)->get('/agency')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agency/home')->where('sreOffer.plan', 'Pro'));

        $this->actingAs($principal)->put('/agency/billing/sre-feed', ['sre_feed' => true])->assertRedirect();
        $this->assertTrue($agency->refresh()->sre_feed);

        $this->actingAs($principal)->get('/agency')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('sreOffer', null));
    }

    public function test_only_the_principal_sees_the_card(): void
    {
        $this->post('http://localhost/agencies/join', $this->form(['sre_feed' => false]));
        $agency = $this->joined();
        $agent = User::factory()->create(); // an office admin: sees the dashboard, can't change billing
        $agency->memberships()->create(['user_id' => $agent->id, 'role' => AgencyRole::Admin, 'status' => 'active', 'joined_at' => now()]);

        $this->actingAs($agent)->withSession(['current_agency_id' => $agency->id])->get('/agency')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('sreOffer', null));
    }

    public function test_socialrealestate_ai_is_the_first_channel(): void
    {
        $this->assertSame('sre', array_key_first(PackageRules::CHANNELS));
    }
}
