<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Http\Middleware\EnsureArea;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Sprint 48.12: assistants work in the agency back office on the office's daily work. */
class AssistantRoleTest extends TestCase
{
    use RefreshDatabase;

    private User $assistant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $agency = Agency::factory()->create();
        User::factory()->memberOf($agency, AgencyRole::Principal)->create(['name' => 'Jess Morgan']);
        $this->assistant = User::factory()->memberOf($agency, AgencyRole::Assistant)->create();
    }

    public function test_an_assistant_lands_in_the_agency_back_office(): void
    {
        $this->actingAs($this->assistant)->get('/dashboard')->assertRedirect('/agency');
        $this->actingAs($this->assistant)->get('/agency')->assertOk();
    }

    public function test_an_assistant_works_on_the_daily_pages(): void
    {
        foreach (['/agency/inbox', '/agency/inspections', '/agency/offers', '/agency/buyer-leads', '/agency/listings', '/agency/pipeline',
            '/agency/newsletters', '/agency/academy'] as $page) {
            $this->actingAs($this->assistant)->get($page)->assertOk();
        }
    }

    public function test_settings_money_and_performance_stay_with_the_principal_and_admins(): void
    {
        $this->actingAs($this->assistant)->get('/agency/billing')->assertForbidden()->assertSee('Only the principal can do this. Ask Jess Morgan.');
        $this->actingAs($this->assistant)->get('/agency/packages')->assertForbidden();
        $this->actingAs($this->assistant)->get('/agency/storefront')->assertForbidden();
        // Approving listings and marketing, and the contact list, stay with principals and admins.
        foreach (['/agency/approvals', '/agency/campaigns', '/agency/contacts'] as $page) {
            $this->actingAs($this->assistant)->get($page)->assertForbidden();
        }
        foreach (['/agency/ads', '/agency/agent-activity', '/agency/goals', '/agency/agent-numbers', '/agency/setup', '/agency/earnings'] as $page) {
            $this->actingAs($this->assistant)->get($page)->assertForbidden()->assertSee('Assistants don’t use this page.');
        }
        $this->actingAs($this->assistant)->get('/agent')->assertForbidden(); // assistants don't sell
    }

    public function test_the_blocked_pages_are_real_routes(): void
    {
        $names = array_keys(Route::getRoutes()->getRoutesByName());
        foreach (EnsureArea::NOT_FOR_ASSISTANTS as $prefix) {
            $this->assertNotEmpty(array_filter($names, fn ($n) => $n === $prefix || str_starts_with($n, $prefix.'.')), $prefix);
        }
    }
}
