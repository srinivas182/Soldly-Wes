<?php

namespace Tests\Feature\Site;

use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 19.6: SoldSolo's home page is a website builder page the owner can edit, published
 * once with the same message as before, and never replaced after that.
 */
class SiteStarterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.platform' => 'localhost']);
        $this->seed(AgencyPlanSeeder::class);
    }

    public function test_the_starter_home_page_is_published_with_its_search_details(): void
    {
        $this->assertSame(0, Artisan::call('soldly:site:starter'));

        $this->get('/')->assertOk()
            ->assertSee('<meta property="og:title" content="Private-sale software for Australian agencies · SoldSolo">', false)
            ->assertSee('"@type":"SoftwareApplication"', false)
            ->assertSee('"@type":"FAQPage"', false)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('site/page')
                ->where('page.sections.0.type', 'hero')
                ->where('page.sections.0.data.primary_href', '/agencies/join')
                // The header's anchors (/#features, /#pricing, /#questions) still land on their sections.
                ->where('page.sections.2.id', 'features')
                ->where('page.sections.5.id', 'pricing')
                ->where('page.sections.6.id', 'questions')
                ->has('page.sections.6.data.items', count((array) config('content.faqs.agency')))
                ->where('live.pricing.kind', 'plans'));
    }

    public function test_the_owners_own_home_page_is_never_replaced(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $builder = app(SiteBuilder::class);
        $home = $builder->home('platform', $admin);
        $builder->saveDraft($home, 'Home', [['type' => 'cta', 'data' => ['heading' => 'My own page']]], [], false, $admin);
        $builder->publish($home, $admin);

        Artisan::call('soldly:site:starter');
        $this->assertStringContainsString('already published', Artisan::output());
        $this->assertSame('My own page', $home->refresh()->published['sections'][0]['data']['heading']);
        $this->assertSame(1, SitePage::query()->count());
    }

    public function test_an_unpublished_draft_is_filled_with_the_starter_content_and_published(): void
    {
        app(SiteBuilder::class)->home('platform');

        Artisan::call('soldly:site:starter');

        $this->assertNotNull(SitePage::query()->sole()->published);
        $this->assertSame('Private-sale software for Australian agencies', SitePage::query()->sole()->published['seo']['title']);
    }
}
