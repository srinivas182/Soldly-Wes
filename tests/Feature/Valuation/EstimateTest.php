<?php

namespace Tests\Feature\Valuation;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Domain\Valuation\Models\SuburbMedian;
use Database\Seeders\SellerPackageSeeder;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class EstimateTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSE = 'http://homes.soldly.test';

    private Suburb $seaview;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'soldly.domains.house' => 'homes.soldly.test',
            'soldly.domains.storefront_base' => 'stores.soldly.test',
            'valuation.estimators' => ['domain', 'suburb_median'],
            'valuation.domain.client_id' => null,
            'valuation.domain.client_secret' => null,
            'valuation.address.driver' => 'suburbs',
        ]);
        $this->seed([SellerPackageSeeder::class, StorefrontSeeder::class]);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC']);
    }

    private function median(int $price, string $type = 'house', ?string $periodEnd = null): void
    {
        SuburbMedian::query()->create([
            'suburb_id' => $this->seaview->id, 'property_type' => $type, 'median_price' => $price,
            'sales_count' => 42, 'period_end' => $periodEnd ?? now()->subMonths(2)->toDateString(),
            'source' => 'Test Property Sales Report',
        ]);
    }

    private function useGnaf(): void
    {
        config(['valuation.meilisearch.host' => 'http://meili.test', 'valuation.address.driver' => 'gnaf']);
    }

    /**
     * @return array<string, mixed>
     */
    private function gnafFake(): array
    {
        $doc = ['id' => 'GAVIC1', 'street_address' => '7 Elm Court', 'locality' => 'Seaview', 'state' => 'VIC', 'postcode' => '3999'];

        return [
            'meili.test/indexes/addresses/search' => Http::response(['hits' => [$doc]]),
            'meili.test/indexes/addresses/documents/GAVIC1' => Http::response($doc),
        ];
    }

    private function domainFake(array $estimate, int $status = 200): array
    {
        return [
            'auth.domain.com.au/*' => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
            'api.domain.com.au/v1/properties/_suggest*' => Http::response([['id' => 'RF-1', 'address' => '7 Elm Court, Seaview VIC 3999']]),
            'api.domain.com.au/v1/properties/RF-1/priceEstimate' => Http::response($estimate, $status),
        ];
    }

    public function test_estimate_form_is_on_storefronts_only(): void
    {
        $this->get(self::HOUSE.'/estimate?address=7 Elm Court')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('storefront/estimate')
            ->where('initialAddress', '7 Elm Court')
            ->has('propertyTypes', 4));

        $this->get('http://localhost/estimate')->assertNotFound();
    }

    public function test_address_suggestions_are_returned_as_json(): void
    {
        $this->getJson(self::HOUSE.'/address-suggestions?q=seaview')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Seaview VIC 3999')
            ->assertJsonPath('data.0.is_street_address', false);

        $this->getJson(self::HOUSE.'/address-suggestions?q=s')->assertJsonPath('data', []);
    }

    public function test_an_address_must_be_chosen_from_the_list(): void
    {
        $this->post(self::HOUSE.'/estimate', ['property_type' => 'house'])->assertSessionHasErrors('address_ref');
        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'suburb:999999', 'property_type' => 'house'])->assertSessionHasErrors('address_ref');
        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'suburb:1', 'property_type' => 'castle', 'bedrooms' => 99])
            ->assertSessionHasErrors(['property_type', 'bedrooms']);
    }

    public function test_a_suburb_gets_an_honest_suburb_median_with_low_confidence(): void
    {
        $this->median(1_000_000);

        $response = $this->post(self::HOUSE.'/estimate', ['address_ref' => 'suburb:'.$this->seaview->id, 'property_type' => 'house', 'bedrooms' => 3]);
        $estimate = PriceEstimate::query()->sole();
        $response->assertRedirect('/estimate/'.$estimate->public_id);

        $this->get(self::HOUSE.'/estimate/'.$estimate->public_id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('storefront/estimate-result')
            ->where('estimate.low', 850000)
            ->where('estimate.mid', 1000000)
            ->where('estimate.high', 1150000)
            ->where('estimate.confidence', 'low')
            ->where('estimate.is_suburb_median', true)
            ->where('estimate.needs_review', true)
            ->where('estimate.bedrooms', 3)
            ->where('estimate.source_label', 'Suburb median for Houses, Test Property Sales Report')
            ->where('startUrl', '/register?estimate='.$estimate->public_id));
    }

    public function test_townhouses_use_the_unit_median_and_old_medians_are_ignored(): void
    {
        $this->median(600_000, 'unit');
        $this->median(900_000, 'house', now()->subYears(3)->toDateString());

        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'suburb:'.$this->seaview->id, 'property_type' => 'townhouse']);
        $this->assertSame(600000, PriceEstimate::query()->latest('id')->value('mid'));

        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'suburb:'.$this->seaview->id, 'property_type' => 'house']);
        $latest = PriceEstimate::query()->latest('id')->first();
        $this->assertNull($latest?->mid);
        $this->assertTrue($latest?->needsReview());
    }

    public function test_street_address_gets_the_domain_estimate(): void
    {
        $this->useGnaf();
        config(['valuation.domain.client_id' => 'id', 'valuation.domain.client_secret' => 'secret']);
        $this->median(1_000_000);
        Http::fake([...$this->gnafFake(), ...$this->domainFake([
            'priceConfidence' => 'high', 'date' => '2026-11-30',
            'lowerPrice' => 115000000, 'midPrice' => 120000000, 'upperPrice' => 125000000,
        ])]);

        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'gnaf:GAVIC1', 'property_type' => 'house'])->assertRedirect();

        $estimate = PriceEstimate::query()->sole();
        $this->assertSame([1150000, 1200000, 1250000], [$estimate->low, $estimate->mid, $estimate->high]);
        $this->assertSame('high', $estimate->confidence?->value);
        $this->assertFalse($estimate->is_suburb_median);
        $this->assertFalse($estimate->needsReview());
        $this->assertSame('7 Elm Court', $estimate->street_address);
        $this->assertSame('2026-11-30', $estimate->source_date?->toDateString());
        Http::assertSent(fn ($request) => str_contains($request->url(), '_suggest') && $request->hasHeader('Authorization', 'Bearer token'));
    }

    public function test_falls_back_to_the_median_when_domain_fails_and_does_not_cache_for_long(): void
    {
        $this->useGnaf();
        config(['valuation.domain.client_id' => 'id', 'valuation.domain.client_secret' => 'secret']);
        $this->median(1_000_000);
        Http::fake([...$this->gnafFake(), ...$this->domainFake([], 500)]);

        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'gnaf:GAVIC1', 'property_type' => 'house']);

        $estimate = PriceEstimate::query()->sole();
        $this->assertTrue($estimate->is_suburb_median);
        $this->assertTrue($estimate->expires_at->lessThan(now()->addHours(2)));
    }

    public function test_repeat_requests_use_the_cached_estimate(): void
    {
        $this->useGnaf();
        config(['valuation.domain.client_id' => 'id', 'valuation.domain.client_secret' => 'secret']);
        Http::fake([...$this->gnafFake(), ...$this->domainFake(['priceConfidence' => 'medium', 'lowerPrice' => 100000000, 'midPrice' => 110000000, 'upperPrice' => 120000000])]);

        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'gnaf:GAVIC1', 'property_type' => 'house']);
        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'gnaf:GAVIC1', 'property_type' => 'house']);

        $this->assertSame(2, PriceEstimate::query()->count());
        $this->assertSame([1100000, 1100000], PriceEstimate::query()->pluck('mid')->all());
        // One address look-up per request, and Domain (token, find, estimate) only for the first.
        Http::assertSentCount(2 + 3);
    }

    public function test_estimates_are_private_to_the_storefront_they_were_made_on(): void
    {
        $this->median(1_000_000);
        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'suburb:'.$this->seaview->id, 'property_type' => 'house']);
        $estimate = PriceEstimate::query()->sole();

        Storefront::query()->create(['name' => 'Other', 'slug' => 'other']);
        $this->get('http://other.stores.soldly.test/estimate/'.$estimate->public_id)->assertNotFound();
        $this->get(self::HOUSE.'/estimate/01JUNKJUNKJUNKJUNKJUNKJUNK')->assertNotFound();
    }

    public function test_estimates_are_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(self::HOUSE.'/estimate', ['address_ref' => 'suburb:'.$this->seaview->id, 'property_type' => 'house'])->assertRedirect();
        }

        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'suburb:'.$this->seaview->id, 'property_type' => 'house'])->assertStatus(429);
    }

    public function test_storefront_hero_now_starts_with_the_estimate(): void
    {
        $this->get(self::HOUSE.'/')->assertInertia(fn (AssertableInertia $page) => $page->where('startUrl', '/estimate'));
    }
}
