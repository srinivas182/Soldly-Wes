<?php

namespace Tests\Feature\Hq;

use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 59.3: the command centre puts the work queue, trends, trials, health and the funnel on one page. */
class CommandCentreTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_command_centre_shows_what_is_waiting_and_how_the_platform_is(): void
    {
        Agency::factory()->create(['name' => 'Harbour Homes', 'licence_verified_at' => null]);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create(['name' => 'Wes Gee']);

        $this->actingAs($admin)->get('http://localhost/admin')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/dashboard')
                ->where('name', 'Wes')
                ->where('queue.total', 1)
                ->where('queue.top.0.title', 'Check the licence for Harbour Homes')
                ->has('centre.trend.mrr', 12)
                ->has('centre.health', 4)
                ->where('centre.health.0.label', 'Email')
                ->has('centre.funnel', 4)
                ->where('centre.trials.ending_7_days', 0)
                ->has('billing.mrr_cents'));
    }
}
