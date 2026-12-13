<?php

namespace Tests\Feature\Site;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Identity\Enums\PlatformRole;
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
 * Sprint 19.4: the super admin builds SoldSolo's site from sections, with drafts, publishing,
 * history, new pages, theme and menus.
 */
class WebsiteBuilderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Storefront $house;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.platform' => 'localhost', 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        $this->seed(AgencyPlanSeeder::class);
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->house = Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
    }

    /** @return list<array<string, mixed>> */
    private function sections(): array
    {
        return [
            ['id' => 'hero-one', 'type' => 'hero', 'hidden' => false, 'data' => ['heading' => 'Sell smarter', 'text' => 'Private sale, done properly.', 'primary_label' => 'Start', 'primary_href' => '/register', 'style' => 'centered']],
            ['id' => 'faq-one', 'type' => 'faq', 'hidden' => false, 'data' => ['heading' => 'Questions', 'items' => [['question' => 'Any lock-in?', 'answer' => 'No.']]]],
            ['id' => 'hidden-one', 'type' => 'cta', 'hidden' => true, 'data' => ['heading' => 'Not shown yet']],
            ['id' => 'pricing-one', 'type' => 'pricing', 'hidden' => false, 'data' => ['heading' => 'Plans']],
        ];
    }

    public function test_only_super_admins_reach_the_builder(): void
    {
        $this->get('/admin/website')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/admin/website')->assertForbidden();
        $support = User::factory()->withTwoFactor()->create();
        $support->forceFill(['platform_role' => PlatformRole::Support])->save();
        $this->actingAs($support)->get('/admin/website')->assertForbidden();

        $this->actingAs($this->admin)->get('/admin/website')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('website/index')
            ->where('site.key', 'platform')
            ->has('sites', 2)
            ->has('pages', 1)
            ->where('pages.0.home', true)
            ->where('pages.0.status', 'draft'));
    }

    public function test_the_home_page_is_built_drafted_previewed_and_published(): void
    {
        $this->actingAs($this->admin)->get('/admin/website');
        $home = SitePage::query()->where('site', 'platform')->where('slug', '')->sole();
        $this->assertNotEmpty($home->draft['sections']);

        // Before publishing, visitors see the built-in home page.
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->component('platform/main-home'));

        $this->actingAs($this->admin)->put("/admin/website/pages/{$home->id}", [
            'title' => 'Home', 'sections' => $this->sections(), 'seo' => ['title' => 'SoldSolo for agencies', 'description' => 'Private sale software.'],
        ])->assertSessionHas('status', 'draft-saved');

        // The draft shows in the preview, not to visitors.
        $this->actingAs($this->admin)->get("/admin/website/pages/{$home->id}/preview")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('site/page')->where('preview', true)->where('page.sections.0.data.heading', 'Sell smarter'));
        auth()->logout();
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->component('platform/main-home'));

        $this->actingAs($this->admin)->post("/admin/website/pages/{$home->id}/publish")->assertSessionHas('status', 'page-published');
        auth()->logout();

        $this->get('/')->assertOk()
            ->assertSee('<meta property="og:title" content="SoldSolo for agencies · SoldSolo">', false)
            ->assertSee('"@type":"FAQPage"', false)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('site/page')
                ->where('preview', false)
                ->has('page.sections', 3) // the hidden section is left out
                ->where('page.sections.0.type', 'hero')
                ->has('live.pricing.items')
                ->where('live.pricing.kind', 'plans'));
        $this->assertSame(1, $home->versions()->count());
    }

    public function test_unsafe_content_is_cleaned_and_unknown_sections_refused(): void
    {
        $home = app(SiteBuilder::class)->home('platform', $this->admin);

        $this->actingAs($this->admin)->put("/admin/website/pages/{$home->id}", ['title' => 'Home', 'sections' => [
            ['id' => 'x"><script>', 'type' => 'hero', 'data' => ['heading' => 'Hello', 'primary_href' => 'javascript:alert(1)', 'secondary_href' => '//evil.example', 'image' => 'http://insecure.example/a.jpg', 'style' => 'weird', 'extra' => 'dropped']],
        ]])->assertSessionHasNoErrors();
        $section = $home->refresh()->draft['sections'][0];
        $this->assertMatchesRegularExpression('/^[a-z0-9]{10}$/', $section['id']);
        $this->assertSame('', $section['data']['primary_href']);
        $this->assertSame('', $section['data']['secondary_href']);
        $this->assertSame('', $section['data']['image']);
        $this->assertSame('split', $section['data']['style']);
        $this->assertArrayNotHasKey('extra', $section['data']);

        $this->actingAs($this->admin)->put("/admin/website/pages/{$home->id}", ['title' => 'Home', 'sections' => [['type' => 'listings', 'data' => []]]])
            ->assertSessionHasErrors('sections.0'); // listings only exist on storefronts
        $this->actingAs($this->admin)->put("/admin/website/pages/{$home->id}", ['title' => 'Home', 'sections' => [['type' => 'hero', 'data' => ['heading' => '']]]])
            ->assertSessionHasErrors('sections.0.data.heading');
    }

    public function test_new_pages_get_their_own_address_and_menu_entry(): void
    {
        $this->actingAs($this->admin)->post('/admin/website/pages', ['title' => 'Why SoldSolo', 'slug' => 'about'])->assertSessionHasErrors('slug');
        $this->actingAs($this->admin)->post('/admin/website/pages', ['title' => 'Why SoldSolo'])->assertRedirect();
        $page = SitePage::query()->where('slug', 'why-soldsolo')->sole();
        $this->actingAs($this->admin)->post('/admin/website/pages', ['title' => 'Why SoldSolo'])->assertSessionHasErrors('slug');

        $this->get('/why-soldsolo')->assertNotFound(); // not published yet

        $this->actingAs($this->admin)->put("/admin/website/pages/{$page->id}", [
            'title' => 'Why SoldSolo', 'in_menu' => true, 'publish' => true,
            'sections' => [['type' => 'rich_text', 'data' => ['heading' => 'Why us', 'body' => "We are **different**.\n\n- Fair\n- Fast"]]],
        ])->assertSessionHas('status', 'page-published');
        auth()->logout();

        $this->get('/why-soldsolo')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('site/page')->where('page.title', 'Why SoldSolo')
            ->where('siteMenu', [['label' => 'Why SoldSolo', 'href' => '/why-soldsolo']]));
        $this->get('/no-such-page')->assertNotFound();
        $this->get('/about')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('platform/about')); // existing pages win
    }

    public function test_history_restore_discard_unpublish_and_delete(): void
    {
        $builder = app(SiteBuilder::class);
        $page = $builder->create('platform', 'Offers', '', $this->admin);
        $builder->saveDraft($page, 'Offers', [['type' => 'cta', 'data' => ['heading' => 'Version one']]], [], false, $this->admin);
        $builder->publish($page, $this->admin);
        $builder->saveDraft($page, 'Offers', [['type' => 'cta', 'data' => ['heading' => 'Version two']]], [], false, $this->admin);
        $builder->publish($page, $this->admin);
        $first = $page->versions()->get()->last();

        $this->actingAs($this->admin)->get("/admin/website/pages/{$page->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->component('website/edit')->has('versions', 2)->where('page.status', 'live')->has('types.hero')->missing('types.listings'));

        $this->actingAs($this->admin)->post("/admin/website/pages/{$page->id}/versions/{$first->id}/restore")->assertSessionHas('status', 'version-restored');
        $this->assertSame('Version one', $page->refresh()->draft['sections'][0]['data']['heading']);
        $this->assertSame('Version two', $page->published['sections'][0]['data']['heading']); // live until published

        $this->actingAs($this->admin)->post("/admin/website/pages/{$page->id}/discard");
        $this->assertSame('Version two', $page->refresh()->draft['sections'][0]['data']['heading']);

        $this->actingAs($this->admin)->post("/admin/website/pages/{$page->id}/unpublish");
        $this->get('/offers')->assertNotFound();

        $this->actingAs($this->admin)->delete("/admin/website/pages/{$page->id}")->assertRedirect('/admin/website?site=platform');
        $this->assertModelMissing($page);
        $home = $builder->home('platform', $this->admin);
        $this->actingAs($this->admin)->delete("/admin/website/pages/{$home->id}")->assertSessionHasErrors('page');
    }

    public function test_soldsolos_storefront_is_built_with_storefront_sections(): void
    {
        $this->actingAs($this->admin)->get('/admin/website?site=house')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('site.key', 'house')->where('related.0.href', '/admin/storefront'));
        $home = SitePage::query()->where('site', 'storefront:'.$this->house->id)->where('slug', '')->sole();
        $this->assertSame('estimate', $home->draft['sections'][1]['type']);

        $this->actingAs($this->admin)->put("/admin/website/pages/{$home->id}", ['title' => 'Home', 'publish' => true, 'sections' => [
            ['type' => 'hero', 'data' => ['heading' => 'Sell privately']], ['type' => 'listings', 'data' => ['count' => '3']], ['type' => 'pricing', 'data' => []],
        ]])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('http://homes.soldly.test/')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('site/page')->where('live.pricing.kind', 'packages')->has('live.listings')->where('storefront.is_house', true));
        $this->get('http://localhost/')->assertInertia(fn (AssertableInertia $p) => $p->component('platform/main-home')); // the platform is separate
    }

    public function test_agency_pages_cannot_be_reached_from_the_admin_builder(): void
    {
        $agency = Agency::factory()->create(['status' => AgencyStatus::Active]);
        $storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $page = app(SiteBuilder::class)->home('storefront:'.$storefront->id);

        $this->actingAs($this->admin)->get("/admin/website/pages/{$page->id}")->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/website?site=harbour')->assertNotFound();
    }

    public function test_theme_menus_logo_and_images(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin)->post('/admin/website/settings', [
            'theme' => ['primary' => '#ffeeaa', 'accent' => 'not-a-colour', 'heading_font' => 'poppins', 'body_font' => 'nope'],
            'menus' => [
                'header' => [['label' => 'Pricing', 'href' => '/#pricing'], ['label' => 'Bad', 'href' => 'javascript:x']],
                'footer' => [['title' => 'Company', 'links' => [['label' => 'Careers', 'href' => '/careers']]]],
            ],
            'logo' => UploadedFile::fake()->image('logo.png', 400, 120),
        ])->assertSessionHas('status', 'settings-saved');

        // Saved but not live until published.
        $this->get('/')->assertInertia(fn (AssertableInertia $p) => $p->where('siteTheme', null));

        $this->actingAs($this->admin)->post('/admin/website/settings', ['publish' => true, 'theme' => ['primary' => '#ffeeaa', 'heading_font' => 'poppins'], 'menus' => [
            'header' => [['label' => 'Pricing', 'href' => '/#pricing']], 'footer' => [],
        ]])->assertSessionHas('status', 'settings-published');
        auth()->logout();

        $this->get('/')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('siteTheme.header', [['label' => 'Pricing', 'href' => '/#pricing']])
            ->where('siteTheme.heading_font', 'poppins')
            ->where('siteTheme.body_font', 'inter')
            ->where('siteTheme.primary_text', '#FFFFFF') // a pale colour is darkened so white text stays readable
            ->whereNot('siteTheme.primary', '#FFEEAA')
            ->where('siteTheme.logo_url', fn ($url) => is_string($url) && str_contains($url, 'site/platform/logo/')));

        $this->actingAs($this->admin)->post('/admin/website/images', ['image' => UploadedFile::fake()->image('room.jpg', 1200, 800)])
            ->assertOk()->assertJsonPath('url', fn ($url) => str_starts_with($url, '/storage/site/platform/images/'));
        $this->actingAs($this->admin)->post('/admin/website/images', ['image' => UploadedFile::fake()->create('x.svg', 2, 'image/svg+xml')])->assertSessionHasErrors('image');
    }
}
