<?php

namespace Tests\Feature\Fixes;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 48.11: fixes found while writing the role test guides. */
class GuideFixesTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.platform' => 'soldly.test', 'soldly.domains.storefront_base' => 'soldly.test']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
    }

    public function test_a_sold_listing_opens_read_only_with_the_reason(): void
    {
        $principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $sold = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $agent->id, 'status' => ListingStatus::Sold, 'sold_at' => now()]);

        foreach ([[$principal, 'agency'], [$agent, 'agent']] as [$user, $area]) {
            $this->actingAs($user)->get("http://soldly.test/{$area}/listings/{$sold->public_id}/edit")->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->component('listing/studio')->where('canEdit', false)
                    ->where('lockReason', 'This home has sold, so the listing is kept as a record and can no longer be changed.'));
        }
        // Changing it is still refused.
        $this->actingAs($agent)->patch("http://soldly.test/agent/listings/{$sold->public_id}", ['headline' => 'x'])->assertForbidden();
        // Someone from another agency still cannot open it.
        $other = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Agent)->create();
        $this->actingAs($other)->get("http://soldly.test/agent/listings/{$sold->public_id}/edit")->assertNotFound();
    }

    public function test_sellers_can_start_a_rental_on_an_agencys_storefront(): void
    {
        $seller = User::factory()->create();
        $this->actingAs($seller)->get('http://harbour.soldly.test/seller/rentals/new')->assertOk();
    }

    public function test_main_site_search_addresses_lead_to_the_storefronts_own_search(): void
    {
        $this->get('http://harbour.soldly.test/buy')->assertRedirect('/properties');
        $this->get('http://harbour.soldly.test/rent')->assertRedirect('/properties?type=rent');
        $this->get('http://harbour.soldly.test/sold')->assertRedirect('/properties?sold=1');
        $this->get('http://soldly.test/buy')->assertOk(); // the main site is unchanged
    }

    public function test_refusals_say_who_can_do_it(): void
    {
        User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Jess Morgan']);
        $admin = User::factory()->memberOf($this->agency, AgencyRole::Admin)->create();
        $this->actingAs($admin)->get('http://soldly.test/agency/billing')->assertForbidden()
            ->assertSee('Only the principal can do this. Ask Jess Morgan.');
    }
}
