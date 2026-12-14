<?php

namespace Tests\Feature\MainSite;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Marketing\Showcase\FeatureCatalogue;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 36.3: pages for agencies and agents, moving in, and the way to an agency's own site. */
class AudiencePagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test',
            'soldly.domains.platform' => 'localhost']);
        $this->seed(AgencyPlanSeeder::class);
    }

    public function test_agency_and_agent_pages_show_their_features_and_the_plans(): void
    {
        $this->get('http://localhost/for-agencies')->assertOk()
            ->assertSee('<link rel="canonical" href="http://localhost/for-agencies">', false)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('platform/audience')->where('audience', 'agencies')
                ->where('area.title', FeatureCatalogue::AREAS['agencies']['title'])->has('connect.groups')->has('plans', 3));
        $this->get('http://localhost/for-agents')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('platform/audience')->where('audience', 'agents')
                ->where('area.title', FeatureCatalogue::AREAS['agents']['title']));
    }

    public function test_move_page_lists_the_systems_from_the_move_tool(): void
    {
        $this->get('http://localhost/move')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('platform/move')
            ->where('systems', ['MRI Vault CRM (VaultRE)', 'MRI Eagle', 'MantisProperty', 'Rex', 'Reapit Sales (Agentbox)'])
            ->where('crms', ['MRI Vault CRM (VaultRE)', 'MRI Eagle', 'Rex', 'Reapit Sales (Agentbox)']));
        $sitemap = $this->get('http://localhost/sitemap.xml')->getContent();
        foreach (['/for-agencies', '/for-agents', '/move'] as $path) {
            $this->assertStringContainsString('http://localhost'.$path.'<', (string) $sitemap);
        }
    }

    public function test_agent_profile_links_to_the_agency_website(): void
    {
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        $store = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour', 'show_on_main_site' => true]);
        $user = User::factory()->create(['name' => 'Sam Reid']);
        $agency->memberships()->create(['user_id' => $user->id, 'role' => 'agent', 'status' => 'active', 'joined_at' => now()]);
        $profile = AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $agency->id, 'user_id' => $user->id, 'slug' => 'sam-reid', 'show_on_storefront' => true]);

        $this->get('http://localhost'.app(AgentDirectory::class)->path($profile))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('agent.agency_website', $store->url()));
        $this->get('http://localhost/agencies/harbour')->assertInertia(fn (AssertableInertia $page) => $page->where('agency.website', $store->url()));
    }
}
