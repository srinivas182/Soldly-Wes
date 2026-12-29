<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 69.2 (owner, 29 Dec 2026): a licensed agent signs up in their own name, on a solo plan. */
class SoloAgentSignUpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'soldsolo.test']);
        $this->seed(AgencyPlanSeeder::class);
        Notification::fake();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'plan' => 'solo-pro', 'interval' => 'month', 'agency_name' => 'Alex Morgan Real Estate', 'slug' => 'alex-morgan',
            'abn' => '51 824 753 556', 'gst_registered' => true, 'licence_number' => 'LIC-20001', 'licence_state' => 'QLD',
            'phone' => '0400 000 111', 'terms' => true, 'own_licence' => true, 'name' => 'Alex Morgan', 'email' => 'alex@morgan.test',
            'password' => 'a-long-Passw0rd!', 'password_confirmation' => 'a-long-Passw0rd!', 'email_code' => '123456', ...$overrides,
        ];
    }

    public function test_the_solo_form_offers_the_solo_plans_only(): void
    {
        $this->get('http://localhost/solo-agents/join?plan=solo-max')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('platform/join')
            ->where('solo', true)
            ->where('selectedPlan', 'solo-max')
            ->where('plans', fn ($plans) => collect($plans)->pluck('slug')->all() === ['solo-start', 'solo-pro', 'solo-max']));
        $this->get('http://localhost/agencies/join')->assertInertia(fn (AssertableInertia $p) => $p->where('solo', false)->has('plans', 3));
    }

    public function test_a_solo_agent_signs_up_for_one_person_and_is_welcomed_without_a_team_step(): void
    {
        $this->post('http://localhost/solo-agents/join', $this->form())->assertRedirect(route('agencies.join.thanks'));

        $user = User::query()->where('email', 'alex@morgan.test')->sole();
        $agency = Agency::query()->where('slug', 'alex-morgan')->sole();
        $this->assertTrue($agency->isSolo());
        $this->assertSame('solo-pro', $agency->subscription?->plan->slug);
        $this->assertSame('LIC-20001', $agency->licence_number);
        $this->assertNull($agency->licence_verified_at, 'HQ checks the licence, as for any agency.');
        $this->assertSame(1, $agency->memberships()->count());

        $this->get('http://localhost/agencies/join/thank-you')->assertInertia(fn (AssertableInertia $p) => $p->where('solo', true));
        $this->get('http://localhost/agency/welcome')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('solo', true)->where('currentAgency.solo', true));
        $this->assertTrue(auth()->user()?->is($user));
    }

    public function test_a_solo_agent_must_confirm_their_licence_lets_them_trade_in_their_own_name(): void
    {
        $this->post('http://localhost/solo-agents/join', $this->form(['own_licence' => false]))->assertSessionHasErrors('own_licence');
        $this->assertNull(User::query()->where('email', 'alex@morgan.test')->first());
    }

    public function test_the_solo_form_takes_solo_plans_only_and_the_agency_form_agency_plans_only(): void
    {
        $this->post('http://localhost/solo-agents/join', $this->form(['plan' => 'pro']))->assertSessionHasErrors('plan');
        $this->post('http://localhost/agencies/join', $this->form(['plan' => 'solo-start']))->assertSessionHasErrors('plan');
    }
}
