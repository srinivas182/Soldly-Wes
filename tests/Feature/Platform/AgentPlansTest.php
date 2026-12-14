<?php

namespace Tests\Feature\Platform;

use App\Domain\Marketing\AgentPlanDrafts;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Mcs\McsPartner;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 35.7: agent plans (Essentials, Growth, Bespoke on application) and the go-independent calculator. */
class AgentPlansTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->seed(AgencyPlanSeeder::class);
        $this->assertSame(3, app(AgentPlanDrafts::class)->add());
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
        app(McsPartner::class)->save(['booking_url' => 'https://calendly.com/mcs/free-call'], $this->admin);
    }

    private function turnOn(string ...$slugs): void
    {
        AgencyPlan::query()->whereIn('slug', $slugs)->update(['active' => true]);
    }

    public function test_the_vision_plans_arrive_as_drafts_for_hq_to_check(): void
    {
        $plans = AgencyPlan::query()->whereIn('slug', ['essentials', 'growth', 'bespoke'])->get()->keyBy('slug');
        $this->assertSame(27500, $plans['essentials']->monthly_price_cents);
        $this->assertSame(49500, $plans['growth']->monthly_price_cents);
        $this->assertTrue($plans['bespoke']->price_on_application);
        $this->assertFalse($plans->contains('active', true));
        $this->assertSame(0, app(AgentPlanDrafts::class)->add()); // never twice, never over HQ's edits
        $this->get('/pricing')->assertInertia(fn (AssertableInertia $page) => $page->where('plans', fn ($p) => collect($p)->pluck('slug')->intersect(['essentials', 'growth', 'bespoke'])->isEmpty()));
    }

    public function test_bespoke_shows_book_a_call_and_can_never_be_bought(): void
    {
        $this->turnOn('essentials', 'bespoke');
        $this->get('/pricing')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans', fn ($plans) => ($b = collect($plans)->firstWhere('slug', 'bespoke')) !== null && $b['price_on_application'] === true
                && str_starts_with((string) $b['book_url'], 'https://calendly.com/mcs/free-call?utm_source=soldsolo')));
        $this->get('/agencies/join')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans', fn ($plans) => collect($plans)->contains('slug', 'essentials') && ! collect($plans)->contains('slug', 'bespoke')));
        $this->post('/agencies/join', ['plan' => 'bespoke', 'interval' => 'month'])->assertSessionHasErrors('plan');
    }

    public function test_hq_marks_a_plan_price_on_application(): void
    {
        $plan = AgencyPlan::query()->where('slug', 'growth')->firstOrFail();
        $this->actingAs($this->admin)->put("/admin/pricing/plans/{$plan->id}", [
            'name' => 'Growth', 'summary' => 'For an agent building a business.', 'monthly_price' => '495', 'yearly_price' => '4950', 'trial_days' => 14,
            'max_offices' => 1, 'max_members' => 1, 'features' => ['Everything in Essentials'], 'highlighted' => false, 'active' => true, 'price_on_application' => true,
        ])->assertSessionHas('status', 'plan-saved');
        $this->assertTrue($plan->fresh()?->price_on_application);
    }

    public function test_the_calculator_page_lists_plans_to_compare_and_the_bespoke_call(): void
    {
        $this->turnOn('essentials', 'growth', 'bespoke');
        $this->get('/go-independent')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/independent')
            ->where('plans', fn ($plans) => collect($plans)->pluck('slug')->contains('essentials') && ! collect($plans)->pluck('slug')->contains('bespoke'))
            ->where('bespoke.name', 'Bespoke'));
    }
}
