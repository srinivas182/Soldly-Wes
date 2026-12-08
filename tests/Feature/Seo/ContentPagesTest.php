<?php

namespace Tests\Feature\Seo;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\Models\SuburbMedian;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ContentPagesTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSE = 'http://homes.soldly.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        $this->seed(StorefrontSeeder::class);
    }

    public function test_every_state_has_a_guide_with_a_short_direct_answer(): void
    {
        $guides = config('content.guides');
        $this->assertEqualsCanonicalizing(['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'], array_keys($guides));

        foreach ($guides as $state => $guide) {
            $words = str_word_count($guide['answer']);
            $this->assertGreaterThanOrEqual(35, $words, "{$state} answer is too short");
            $this->assertLessThanOrEqual(60, $words, "{$state} answer is too long");
            $this->assertNotEmpty($guide['sections']);
        }
    }

    public function test_guides_are_drafts_until_published(): void
    {
        $this->get(self::HOUSE.'/guides/selling-privately-in-nsw')->assertOk()
            ->assertSee('noindex, nofollow', false)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/guide')->where('published', false)->where('guide.name', 'New South Wales'));

        config(['content.guides_published' => ['NSW']]);

        $response = $this->get(self::HOUSE.'/guides/selling-privately-in-nsw');
        $response->assertSee('<link rel="canonical" href="http://homes.soldly.test/guides/selling-privately-in-nsw">', false)
            ->assertSee('"@type":"Article"', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('published', true));

        $this->get(self::HOUSE.'/guides')->assertInertia(fn (AssertableInertia $page) => $page->has('guides', 8));
    }

    public function test_guides_live_on_the_house_storefront_only(): void
    {
        Storefront::query()->create(['name' => 'Other', 'slug' => 'other']);

        $this->get('http://other.stores.soldly.test/guides')->assertNotFound();
        $this->get('http://localhost/guides')->assertNotFound();
        $this->get(self::HOUSE.'/guides/selling-privately-in-xx')->assertNotFound();
    }

    public function test_suburb_pages_are_indexed_only_with_real_content(): void
    {
        $suburb = Suburb::factory()->create(['name' => 'Seaview', 'state' => 'VIC', 'postcode' => '3999']);
        $url = self::HOUSE.'/sell-privately/vic/'.$suburb->slug;

        $this->get($url)->assertOk()->assertSee('noindex, nofollow', false)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('storefront/suburb')
            ->where('medians.house', null)
            ->where('buyers', null)
            ->where('guide.name', 'Victoria'));

        SuburbMedian::query()->create(['suburb_id' => $suburb->id, 'property_type' => 'house', 'median_price' => 1050000, 'sales_count' => 42, 'period_end' => now()->subMonth()->toDateString(), 'source' => 'Victorian Property Sales Report']);

        $this->get($url)->assertSee('<link rel="canonical"', false)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('medians.house.price', 1050000)
            ->where('medians.house.source', 'Victorian Property Sales Report'));

        $this->get(self::HOUSE.'/sell-privately/nsw/'.$suburb->slug)->assertNotFound();
    }
}
