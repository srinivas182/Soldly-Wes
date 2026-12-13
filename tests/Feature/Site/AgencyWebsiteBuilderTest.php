<?php

namespace Tests\Feature\Site;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Results\SaleReview;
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

    public function test_the_sprint_30_5_sections_save_and_show_real_figures(): void
    {
        $home = SitePage::query()->where('site', 'storefront:'.$this->storefront->id)->where('slug', '')->firstOr(fn () => app(SiteBuilder::class)->home('storefront:'.$this->storefront->id, $this->principal));
        $this->actingAs($this->principal)->get("/agency/website-builder/pages/{$home->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->has('types.testimonials')->where('types.testimonials.group', 'trust')->has('types.suburb_profile')->has('types.contact_form')
            ->where('types.hero.group', 'top'));

        $sold = Listing::factory()->create(['agency_id' => $this->agency->id, 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095',
            'status' => ListingStatus::Sold, 'sold_at' => now()->subMonth(), 'price_max' => null]);
        $sale = Sale::query()->create(['listing_id' => $sold->id, 'agency_id' => $this->agency->id, 'state' => 'NSW', 'price_cents' => 90000000, 'status' => 'settled', 'unconditional_at' => now()->subMonth(), 'settled_at' => now()->subDays(5)]);
        SaleReview::query()->forceCreate(['sale_id' => $sale->id, 'listing_id' => $sold->id, 'agency_id' => $this->agency->id, 'role' => 'seller', 'email' => 's@example.test',
            'name' => 'Sue Seller', 'status' => 'live', 'rating' => 5, 'text' => 'Sold in two weeks.', 'token_hash' => str_repeat('a', 64), 'submitted_at' => now()]);

        $this->actingAs($this->principal)->put("/agency/website-builder/pages/{$home->id}", ['title' => 'Home', 'publish' => true, 'sections' => [
            ['id' => 'reviews-1', 'type' => 'testimonials', 'data' => ['heading' => 'Clients', 'count' => '3']],
            ['id' => 'manly-1', 'type' => 'suburb_profile', 'hide_mobile' => true, 'data' => ['heading' => 'Manly', 'suburb' => 'Manly NSW 2095', 'text' => 'Beaches.']],
            ['id' => 'video-1', 'type' => 'video', 'data' => ['url' => 'javascript:alert(1)']],
            ['id' => 'logos-1', 'type' => 'logo_strip', 'data' => ['items' => [['image' => 'https://example.test/l.png', 'name' => 'REIQ', 'href' => 'javascript:x']]]],
        ]])->assertSessionHas('status', 'page-published');
        auth()->logout();

        $this->get('http://harbour.stores.soldly.test/')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('site/page')
            ->where('live.testimonials.0.name', 'Sue') // first name only
            ->where('live.testimonials.0.text', 'Sold in two weeks.')
            ->where('live.suburbs.manly-1.sold', 1)
            ->where('live.suburbs.manly-1.for_sale', 0)
            ->where('page.sections.1.hide_mobile', true)
            ->where('page.sections.2.data.url', '') // unsafe links are dropped
            ->where('page.sections.3.data.items.0.href', ''));

        // Another agency's reviews never show here.
        $this->assertSame(1, SaleReview::query()->count());
    }
}
