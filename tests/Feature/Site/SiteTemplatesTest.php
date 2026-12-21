<?php

namespace Tests\Feature\Site;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Site\Ai\PageAi;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Domain\Site\Templates\SiteTemplate;
use App\Domain\Site\Templates\SiteTemplates;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 30.7: page limits and AI allowance by tier, and ready-made websites applied as drafts. */
class SiteTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private Storefront $storefront;

    private User $principal;

    private AgencyPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.platform' => 'localhost', 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        $this->seed(AgencyPlanSeeder::class);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->plan = AgencyPlan::query()->where('slug', 'pro')->firstOrFail();
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active, 'phone' => '02 9999 0000', 'email' => 'hello@harbour.test']);
        AgencySubscription::query()->create(['agency_id' => $this->agency->id, 'agency_plan_id' => $this->plan->id, 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        $this->storefront = Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour', 'about' => 'Family-run since 2009.']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
    }

    private function site(): string
    {
        return SiteBuilder::forStorefront($this->storefront);
    }

    public function test_ten_templates_are_built_in_and_shown_with_what_the_tier_allows(): void
    {
        $this->assertSame(['classic', 'modern', 'coastal', 'prestige', 'rural', 'rentals', 'urban', 'boutique', 'family', 'newhomes'], SiteTemplate::query()->ordered()->pluck('key')->all());
        $this->plan->update(['allowed_templates' => ['classic', 'modern'], 'page_limit' => 25]);

        $this->actingAs($this->principal)->get('/agency/website-builder')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('pageLimit', 25)
            ->where('pagesUsed', 1)
            ->has('templates', 10)
            ->where('templates.0.allowed', true)
            ->where('templates.2.allowed', false)
            ->where('templates.0.pages', ['Home', 'Our story', 'Selling', 'Renting', 'Get in touch'])
            ->where('manageTemplates', null));
    }

    public function test_applying_a_template_makes_drafts_filled_with_the_agency_and_publishes_nothing(): void
    {
        $this->actingAs($this->principal)->get('/agency/website-builder');
        $home = SitePage::query()->where('site', $this->site())->where('slug', '')->sole();
        $before = $home->published;

        $this->actingAs($this->principal)->post('/agency/website-builder/templates/modern/apply')->assertSessionHas('status', 'template-applied');

        $this->assertSame(5, SitePage::query()->where('site', $this->site())->count());
        $home->refresh();
        $this->assertSame($before, $home->published); // visitors see nothing new
        $sections = $home->draft['sections'];
        $this->assertSame('split_photo', $sections[0]['data']['style']);
        $this->assertSame('/images/site-templates/library/house-contemporary.jpg', $sections[0]['data']['image']);
        $this->assertTrue($sections[0]['data']['show_search']);
        $this->assertSame('modern', $home->draft['look']);
        $this->assertGreaterThanOrEqual(10, count($sections));
        $this->assertSame('portraits', collect($sections)->firstWhere('type', 'team')['data']['style']); // Sprint 51.7: the team on the home page
        $contact = SitePage::query()->where('site', $this->site())->where('slug', 'get-in-touch')->sole();
        $this->assertSame('Call 02 9999 0000 or email hello@harbour.test. Or send a message and we will reply within one business day.', $contact->draft['sections'][0]['data']['text']);
        $this->assertNull($contact->published);
        $story = SitePage::query()->where('site', $this->site())->where('slug', 'our-story')->sole();
        $this->assertStringStartsWith('Family-run since 2009.', $story->draft['sections'][1]['data']['text']);

        // Applying again replaces the drafts instead of adding pages.
        $this->actingAs($this->principal)->post('/agency/website-builder/templates/classic/apply')->assertSessionHas('status', 'template-applied');
        $this->assertSame(5, SitePage::query()->where('site', $this->site())->count());
    }

    public function test_the_preview_shows_the_template_with_the_agencys_details(): void
    {
        $this->actingAs($this->principal)->get('/agency/website-builder/templates/prestige/preview')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('site/page')
            ->where('preview', true)
            ->where('page.sections.0.data.eyebrow', 'Harbour Realty · Prestige')
            ->where('page.look', 'prestige')
            ->where('live.examples', true) // example homes only in the preview
            ->where('live.listings.0.example', true));
        $this->assertSame(0, SitePage::query()->where('site', $this->site())->count()); // nothing saved
    }

    public function test_the_page_limit_stops_new_pages_but_never_removes_any(): void
    {
        $this->plan->update(['page_limit' => 3]);
        $this->actingAs($this->principal)->get('/agency/website-builder');
        $this->actingAs($this->principal)->post('/agency/website-builder/pages', ['title' => 'Careers'])->assertRedirect();
        $this->actingAs($this->principal)->post('/agency/website-builder/pages', ['title' => 'Awards'])->assertRedirect();
        $this->actingAs($this->principal)->post('/agency/website-builder/pages', ['title' => 'One too many'])
            ->assertSessionHasErrors(['slug' => 'Your Pro plan includes 3 pages and you have 3. Delete a page you don\'t need, or change plan in Billing for more.']);

        // A template needing more pages than are left is refused before anything changes.
        $this->actingAs($this->principal)->post('/agency/website-builder/templates/classic/apply')->assertSessionHasErrors(['slug']);
        $this->assertSame(3, SitePage::query()->where('site', $this->site())->count());

        // Moving to a smaller tier keeps every page.
        $this->plan->update(['page_limit' => 1]);
        $this->assertSame(3, SitePage::query()->where('site', $this->site())->count());
    }

    public function test_templates_outside_the_tier_are_refused(): void
    {
        $this->plan->update(['allowed_templates' => ['classic']]);
        $this->actingAs($this->principal)->post('/agency/website-builder/templates/prestige/apply')
            ->assertSessionHasErrors(['template' => "Prestige isn't included in your plan. Change plan in Billing to use it."]);
    }

    public function test_the_tier_sets_the_ai_allowance(): void
    {
        $this->assertSame((int) config('ai.site_monthly_limit'), app(PageAi::class)->allowance($this->storefront));
        $this->plan->update(['ai_allowance' => 150]);
        $this->assertSame(150, app(PageAi::class)->allowance($this->storefront->refresh()));
    }

    public function test_hq_saves_a_site_as_a_template_and_retires_templates(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/website?site=house')->assertInertia(fn (AssertableInertia $p) => $p->has('manageTemplates', 10)->has('templates', 10));

        $this->actingAs($admin)->post('/admin/website/templates?site=house', ['name' => 'Soldly style', 'description' => 'Like our own site.'])->assertSessionHas('status', 'template-saved');
        $saved = SiteTemplate::query()->where('key', 'soldly-style')->sole();
        $this->assertFalse($saved->builtin);
        $this->assertSame('', $saved->pages[0]['slug']);

        $this->actingAs($admin)->post('/admin/website/templates/rural/toggle?site=house')->assertSessionHas('status', 'template-retired');
        $this->assertFalse(app(SiteTemplates::class)->forSite($this->storefront)->contains('key', 'rural'));

        $this->actingAs($admin)->put("/admin/pricing/plans/{$this->plan->id}", ['name' => 'Pro', 'summary' => 'x', 'monthly_price' => '229', 'yearly_price' => '2290', 'trial_days' => 14,
            'features' => ['a'], 'page_limit' => 25, 'ai_allowance' => 80, 'allowed_templates' => ['classic', 'modern']])->assertSessionHas('status', 'plan-saved');
        $this->plan->refresh();
        $this->assertSame(25, $this->plan->page_limit);
        $this->assertSame(80, $this->plan->ai_allowance);
        $this->assertSame(['classic', 'modern'], $this->plan->allowed_templates);

        // Agencies can't manage templates.
        $this->actingAs($this->principal)->post('/agency/website-builder/templates/classic/toggle')->assertStatus(405);
    }
}
