<?php

namespace Tests\Feature\Seo;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Marketing\Showcase\AgencyFaqs;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Domain\Valuation\Models\SuburbMedian;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSE = 'http://homes.soldly.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost', 'valuation.estimators' => ['suburb_median'], 'valuation.address.driver' => 'suburbs']);
        $this->seed([AgencyPlanSeeder::class, SellerPackageSeeder::class, StorefrontSeeder::class]);
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonLd(TestResponse $response): array
    {
        preg_match('#<script type="application/ld\+json">(.+?)</script>#s', (string) $response->getContent(), $m);
        $this->assertNotEmpty($m, 'No JSON-LD found');

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $ld
     * @return list<string>
     */
    private function types(array $ld): array
    {
        return array_column($ld['@graph'], '@type');
    }

    public function test_agency_landing_has_full_metadata_and_structured_data(): void
    {
        $response = $this->get('http://localhost/'); // back on "/" since Sprint 36.1

        $response->assertSee('<meta name="robots" content="index, follow, max-image-preview:large">', false)
            ->assertSee('<link rel="canonical" href="http://localhost/">', false)
            ->assertSee('<meta property="og:title" content="Build your own agency. Win more sellers. · SoldSolo">', false) // Sprint 65.1
            ->assertSee('<meta name="description" content="Your brand, website, CRM and portals in one login', false)
            ->assertSee('<html lang="en-AU">', false)
            ->assertDontSee('fonts.bunny.net');

        $ld = $this->jsonLd($response);
        $this->assertSame(['Organization', 'WebSite', 'SoftwareApplication', 'FAQPage'], $this->types($ld));
        $offers = $ld['@graph'][2]['offers'];
        $this->assertSame(['Starter', 'Pro', 'Network'], array_column($offers, 'name'));
        $this->assertSame('149.00', $offers[0]['price']);
        $this->assertSame('AUD', $offers[0]['priceCurrency']);
        $this->assertSame(count(app(AgencyFaqs::class)->all()), count($ld['@graph'][3]['mainEntity']));
    }

    public function test_faq_answers_on_the_page_match_the_structured_data(): void
    {
        $response = $this->get('http://localhost/');
        $ld = $this->jsonLd($response);

        $response->assertInertia(fn (AssertableInertia $page) => $page->where('faqs', app(AgencyFaqs::class)->all()));
        $this->assertSame(app(AgencyFaqs::class)->all()[0]['answer'], $ld['@graph'][3]['mainEntity'][0]['acceptedAnswer']['text']);
    }

    public function test_storefront_home_describes_its_offers_and_agency_storefronts_are_estate_agents(): void
    {
        $house = $this->jsonLd($this->get(self::HOUSE.'/'));
        $this->assertSame(['Organization', 'WebSite', 'FAQPage', 'Service'], $this->types($house));
        $this->assertSame('SoldSolo Homes', $house['@graph'][0]['name']);

        $agency = Agency::factory()->create(['name' => 'Northbank Property', 'status' => AgencyStatus::Active, 'phone' => '07 5555 0100']);
        Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Northbank Private Sale', 'slug' => 'northbank']);
        $ld = $this->jsonLd($this->get('http://northbank.stores.soldly.test/'));
        $this->assertSame('RealEstateAgent', $ld['@graph'][0]['@type']);
        $this->assertSame('Northbank Property', $ld['@graph'][0]['name']);
        $this->assertSame('07 5555 0100', $ld['@graph'][0]['telephone']);
    }

    public function test_private_and_utility_pages_are_noindex_without_canonical(): void
    {
        $suburb = Suburb::factory()->create();
        SuburbMedian::query()->create(['suburb_id' => $suburb->id, 'property_type' => 'house', 'median_price' => 900000, 'period_end' => now()->subMonth()->toDateString(), 'source' => 'Test']);
        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'suburb:'.$suburb->id, 'property_type' => 'house']);
        $estimate = PriceEstimate::query()->sole();

        foreach ([self::HOUSE.'/estimate/'.$estimate->public_id, self::HOUSE.'/register', 'http://localhost/login', 'http://localhost/demo'] as $url) {
            $this->get($url)->assertSee('<meta name="robots" content="noindex, nofollow">', false)->assertDontSee('rel="canonical"', false)->assertDontSee('application/ld+json', false);
        }

        $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create())
            ->get('http://localhost/admin')->assertSee('noindex, nofollow', false);
    }

    public function test_draft_legal_pages_are_not_indexed_until_reviewed(): void
    {
        $this->get('http://localhost/privacy')->assertSee('noindex, nofollow', false);

        config(['soldly.legal.reviewed' => true]);
        $this->get('http://localhost/privacy')->assertSee('<link rel="canonical" href="http://localhost/privacy">', false);
    }

    public function test_canonical_drops_query_strings(): void
    {
        $this->get(self::HOUSE.'/?utm_source=chatgpt.com')->assertSee('<link rel="canonical" href="http://homes.soldly.test/">', false);
    }

    public function test_structured_data_cannot_break_out_of_the_script_tag(): void
    {
        $house = Storefront::query()->where('is_house', true)->sole();
        $house->update(['name' => 'Evil </script><script>alert(1)</script>']);

        $this->get(self::HOUSE.'/')->assertDontSee('</script><script>alert(1)', false);
    }

    public function test_robots_allows_answer_engines_and_points_to_the_sitemap(): void
    {
        $robots = (string) $this->get('http://localhost/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();

        foreach (['GPTBot', 'OAI-SearchBot', 'PerplexityBot', 'ClaudeBot', 'Google-Extended'] as $bot) {
            $this->assertStringContainsString("User-agent: {$bot}\nAllow: /", $robots);
        }
        $this->assertStringContainsString('Disallow: /admin', $robots);
        $this->assertStringContainsString('Sitemap: http://localhost/sitemap.xml', $robots);
        $this->assertStringContainsString('Sitemap: http://homes.soldly.test/sitemap.xml', (string) $this->get(self::HOUSE.'/robots.txt')->getContent());
    }

    public function test_sitemaps_list_only_indexable_pages_for_each_site(): void
    {
        $platform = (string) $this->get('http://localhost/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>http://localhost/help</loc>', $platform);
        foreach (['/buy', '/rent', '/sold', '/agents', '/sell', '/sell/privately', '/pricing', '/websites', '/join', '/go-independent'] as $path) {
            $this->assertStringContainsString("<loc>http://localhost{$path}</loc>", $platform); // the main site (Sprint 29.10)
        }
        $this->assertStringNotContainsString('/demo', $platform);
        $this->assertStringNotContainsString('/estimate', $platform);

        $thin = Suburb::factory()->create(['name' => 'Quietville', 'state' => 'VIC']);
        $withMedian = Suburb::factory()->create(['name' => 'Seaview', 'state' => 'VIC']);
        SuburbMedian::query()->create(['suburb_id' => $withMedian->id, 'property_type' => 'house', 'median_price' => 900000, 'period_end' => now()->subMonth()->toDateString(), 'source' => 'Test']);
        $popular = Suburb::factory()->create(['name' => 'Popular', 'state' => 'NSW']);
        foreach (range(1, 3) as $i) {
            BuyerSearch::query()->create(['user_id' => User::factory()->create()->id, 'property_types' => [], 'token' => Str::random(48), 'confirmed_at' => now()])->suburbs()->sync([$popular->id]);
        }
        config(['content.guides_published' => ['NSW']]);

        $house = (string) $this->get(self::HOUSE.'/sitemap.xml')->getContent();
        $this->assertStringContainsString('<loc>http://homes.soldly.test/estimate</loc>', $house);
        $this->assertStringContainsString('/guides/selling-privately-in-nsw', $house);
        $this->assertStringNotContainsString('/guides/selling-privately-in-vic', $house);
        $this->assertStringContainsString('/sell-privately/vic/'.$withMedian->slug, $house);
        $this->assertStringContainsString('/sell-privately/nsw/'.$popular->slug, $house);
        $this->assertStringNotContainsString($thin->slug, $house);
    }

    public function test_llms_txt_summarises_each_site(): void
    {
        $platform = (string) $this->get('http://localhost/llms.txt')->assertOk()->getContent();
        $this->assertStringStartsWith("# SoldSolo\n", $platform);
        $this->assertStringContainsString('homes for sale and rent from local agencies and private sellers', $platform);
        $this->assertStringContainsString('(http://localhost/agents)', $platform);
        $this->assertStringContainsString('(http://localhost/help)', $platform);

        $house = (string) $this->get(self::HOUSE.'/llms.txt')->getContent();
        $this->assertStringStartsWith("# SoldSolo Homes\n", $house);
        $this->assertStringContainsString('free price estimate', $house);
    }
}
