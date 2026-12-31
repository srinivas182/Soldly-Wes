<?php

namespace Tests\Feature\Hq;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 59.4: agencies with filters, search, a health score and the agency panel. */
class AgenciesPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_agencies_show_health_filters_search_and_the_panel(): void
    {
        // Fixed slugs and emails: random ones could contain "bay" and match the search below.
        $agency = Agency::factory()->create(['name' => 'Harbour Homes', 'slug' => 'harbour-homes', 'email' => 'office@harbour.example', 'licence_number' => 'NSW-12345', 'licence_verified_at' => null]);
        Agency::factory()->create(['name' => 'Bay Realty', 'slug' => 'bay-realty', 'email' => 'office@bayrealty.example', 'licence_verified_at' => now()]);
        User::factory()->memberOf($agency, AgencyRole::Principal)->create(['name' => 'Priya Shah', 'email' => 'priya@harbour.example', 'last_login_at' => now()->subDay()]);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->get('http://localhost/admin/agencies?filter=licence')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/agencies')
                ->where('filter', 'licence')
                ->has('agencies.data', 1)
                ->where('agencies.data.0.name', 'Harbour Homes')
                ->where('agencies.data.0.health.parts.signed_in', true)
                ->where('agencies.data.0.health.parts.listings_live', false)
                ->where('agencies.data.0.health.people', 1)
                ->where('counts.all', 2)
                ->where('counts.licence', 1)
                ->where('panel', null));

        $this->actingAs($admin)->get('http://localhost/admin/agencies?q=bay')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('agencies.data', 1)->where('agencies.data.0.name', 'Bay Realty'));

        $this->actingAs($admin)->get('http://localhost/admin/agencies?agency='.$agency->id)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('panel.name', 'Harbour Homes')
                ->where('panel.principal.email', 'priya@harbour.example')
                ->where('panel.licence_verified', false)
                ->where('panel.support_grant', null)
                ->has('panel.health.score'));

        // Older links said "overdue".
        $this->actingAs($admin)->get('http://localhost/admin/agencies?filter=overdue')->assertInertia(fn (AssertableInertia $page) => $page->where('filter', 'attention'));
    }
}
