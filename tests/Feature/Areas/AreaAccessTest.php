<?php

namespace Tests\Feature\Areas;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AreaAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_sends_each_person_to_their_best_area(): void
    {
        $agency = Agency::factory()->create();

        $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create())->get('/dashboard')->assertRedirect('/admin');
        $this->actingAs(User::factory()->memberOf($agency, AgencyRole::Principal)->create())->get('/dashboard')->assertRedirect('/agency');
        $this->actingAs(User::factory()->memberOf($agency, AgencyRole::Agent)->create())->get('/dashboard')->assertRedirect('/agent');

        $seller = User::factory()->create();
        Listing::factory()->create(['seller_id' => $seller->id]);
        $this->actingAs($seller)->get('/dashboard')->assertRedirect('/seller');

        $this->actingAs(User::factory()->create())->get('/dashboard')->assertRedirect('/buyer');
    }

    public function test_areas_are_closed_to_people_who_cannot_use_them(): void
    {
        $agency = Agency::factory()->create();
        $buyer = User::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $assistant = User::factory()->memberOf($agency, AgencyRole::Assistant)->create();

        $this->actingAs($buyer)->get('/buyer')->assertOk();
        $this->actingAs($buyer)->get('/seller')->assertForbidden();
        $this->actingAs($buyer)->get('/agent')->assertForbidden();
        $this->actingAs($buyer)->get('/agency')->assertForbidden();

        $this->actingAs($agent)->get('/agent')->assertOk();
        // 48.14 (test case SIGN-04): the agency home sends an agent to their own back office; other agency pages stay closed.
        $this->actingAs($agent)->get('/agency')->assertRedirect('/agent');
        $this->actingAs($agent)->get('/agency/team')->assertForbidden();

        $this->actingAs($assistant)->get('/agent')->assertForbidden();
    }

    public function test_unverified_people_are_asked_to_verify_their_email(): void
    {
        $this->actingAs(User::factory()->unverified()->create())->get('/buyer')->assertRedirect('/verify-email');
    }

    public function test_area_pages_render_with_demo_data(): void
    {
        $this->seed(DemoSeeder::class);
        $jess = User::query()->where('email', 'jess@northbank.soldly.test')->firstOrFail();
        $sam = User::query()->where('email', 'sam@northbank.soldly.test')->firstOrFail();
        $kate = User::query()->where('email', 'kate@seller.soldly.test')->firstOrFail();
        $mia = User::query()->where('email', 'mia@buyer.soldly.test')->firstOrFail();

        $this->actingAs($jess)->get('/agency')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/home')
            ->where('agencyName', 'Northbank Property')
            ->where('stats.activeListings', 3) // Raj's 14 Ridge Street is an HQ private sale (Sprint 69.4)
            ->where('stats.drafts', 1)
            ->where('stats.team', 5) // Sprint 48.8: the agency admin
            ->has('portalRows', 4));

        $this->actingAs($sam)->get('/agent')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agent/home')
            ->has('enquiries', 2)
            ->has('inspections', 0)); // the demo's two open homes are private sellers', not Sam's (Sprint 24.1)

        $this->actingAs($kate)->get('/seller')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/seller/home')
            ->has('listings', 1)
            ->where('listings.0.address', '7 Elm Court, Seaview QLD 4561')
            ->where('listings.0.statusLabel', 'Under offer'));

        $this->actingAs($mia)->get('/buyer')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/buyer/home')
            ->has('matches')
            ->has('readiness', 5)
            ->has('next'));
    }

    public function test_area_switcher_lists_every_area_the_person_can_use(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();

        $this->actingAs($principal)->get('/agency')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('areas.0.key', 'agency')
            ->where('areas.1.key', 'agent')
            ->where('areas.2.key', 'buyer'));
    }

    public function test_design_system_page_is_for_platform_staff(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/design-system')->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create())->get('/admin/design-system')->assertOk();
    }
}
