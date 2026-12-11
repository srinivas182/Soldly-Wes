<?php

namespace Tests\Feature\Site;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 19.5: agencies build their storefront pages and menus with the same builder, inside
 * their own brand, and can reach only their own storefront.
 */
class AgencyWebsiteBuilderTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private Storefront $storefront;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.platform' => 'localhost', 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        $this->seed(AgencyPlanSeeder::class);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        [$this->agency, $this->storefront, $this->principal] = $this->agency('Harbour Realty', 'harbour', '#123A5C');
    }

    /** @return array{Agency, Storefront, User} */
    private function agency(string $name, string $slug, string $colour): array
    {
        $agency = Agency::factory()->create(['name' => $name, 'status' => AgencyStatus::Active]);
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', 'pro')->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        $storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => $name, 'slug' => $slug, 'primary_color' => $colour]);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();

        return [$agency, $storefront, $principal];
    }

    public function test_principals_build_their_storefront_pages_in_their_own_brand(): void
    {
        $this->actingAs($this->principal)->get('/agency/website-builder')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('website/index')
            ->where('shell', 'agency')
            ->where('base', '/agency/website-builder')
            ->where('site.key', 'storefront')
            ->where('themeEditable', false)
            ->has('sites', 1)
            ->where('related.0.href', '/agency/marketing'));
        $home = SitePage::query()->where('site', 'storefront:'.$this->storefront->id)->where('slug', '')->sole();

        $this->actingAs($this->principal)->get("/agency/website-builder/pages/{$home->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->component('website/edit')->has('types.listings')->has('types.team')->has('types.estimate'));
        $this->actingAs($this->principal)->put("/agency/website-builder/pages/{$home->id}", ['title' => 'Home', 'publish' => true, 'sections' => [
            ['type' => 'hero', 'data' => ['heading' => 'Harbour sells homes', 'style' => 'dark']],
            ['type' => 'listings', 'data' => ['count' => '3']],
            ['type' => 'team', 'data' => []],
        ]])->assertSessionHas('status', 'page-published');
        auth()->logout();

        $this->get('http://harbour.stores.soldly.test/')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('site/page')
            ->where('page.sections.0.data.heading', 'Harbour sells homes')
            ->where('storefront.primary_color', '#123A5C')
            ->has('live.listings')
            ->has('live.team'));
        // Other storefronts are untouched.
        $this->get('http://homes.soldly.test/')->assertInertia(fn (AssertableInertia $p) => $p->component('storefront/home'));
    }

    public function test_only_menus_change_on_a_storefront_and_the_brand_kit_keeps_the_look(): void
    {
        Storage::fake('public');
        $this->actingAs($this->principal)->get('/agency/website-builder');

        $this->actingAs($this->principal)->post('/agency/website-builder/settings', [
            'publish' => true,
            'theme' => ['primary' => '#FF0000', 'heading_font' => 'poppins'],
            'logo' => UploadedFile::fake()->image('logo.png', 300, 100),
            'menus' => ['header' => [['label' => 'Our listings', 'href' => '/properties']], 'footer' => [['title' => 'Areas', 'links' => [['label' => 'Seaview', 'href' => '/properties?suburb=Seaview']]]]],
        ])->assertSessionHas('status', 'settings-published');
        auth()->logout();

        $this->get('http://harbour.stores.soldly.test/properties')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('siteTheme.header', [['label' => 'Our listings', 'href' => '/properties']])
            ->where('siteTheme.footer.0.title', 'Areas')
            ->where('siteTheme.logo_url', null)
            ->where('siteTheme.heading_font', 'inter'));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_agencies_reach_only_their_own_storefront(): void
    {
        [, $other] = $this->agency('Other Realty', 'other', '#334455');
        $theirs = app(SiteBuilder::class)->home('storefront:'.$other->id);
        $platform = app(SiteBuilder::class)->home('platform');

        $this->actingAs($this->principal)->get("/agency/website-builder/pages/{$theirs->id}")->assertNotFound();
        $this->actingAs($this->principal)->put("/agency/website-builder/pages/{$platform->id}", ['title' => 'Home', 'sections' => []])->assertNotFound();
        $this->actingAs($this->principal)->get('/admin/website')->assertForbidden();
    }

    public function test_agents_cannot_change_the_storefront(): void
    {
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();

        $this->actingAs($agent)->get('/agency/website-builder')->assertForbidden();
    }

    public function test_an_agency_without_a_storefront_is_told_to_set_one_up(): void
    {
        $this->storefront->delete();

        $this->actingAs($this->principal)->get('/agency/website-builder')->assertNotFound();
    }
}
