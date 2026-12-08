<?php

namespace Tests\Feature\Valuation;

use App\Domain\Geo\Address\AddressfinderLookup;
use App\Domain\Geo\Address\AddressLookup;
use App\Domain\Geo\Address\GnafAddressLookup;
use App\Domain\Geo\Address\ResilientAddressLookup;
use App\Domain\Geo\Address\SuburbAddressLookup;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\SuburbSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AddressLookupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([['Seaview', '3999', 'VIC'], ['Seaview Downs', '5049', 'SA'], ['Bayview', '2104', 'NSW'], ['Seaview', '4870', 'QLD']] as [$name, $pc, $state]) {
            Suburb::factory()->create(['name' => $name, 'postcode' => $pc, 'state' => $state]);
        }
    }

    public function test_suburb_search_ranks_exact_then_prefix_then_contains(): void
    {
        $names = app(SuburbSearch::class)->search('seaview')->map(fn ($s) => $s->name.' '.$s->state)->all();
        $this->assertSame(['Seaview QLD', 'Seaview VIC', 'Seaview Downs SA'], $names);

        $this->assertSame(['Bayview'], app(SuburbSearch::class)->search('view nsw')->pluck('name')->all());
    }

    public function test_suburb_search_handles_postcodes_and_states(): void
    {
        $this->assertSame('VIC', app(SuburbSearch::class)->search('3999')->sole()->state);
        $this->assertSame('QLD', app(SuburbSearch::class)->search('Seaview, QLD')->sole()->state);
        $this->assertSame('5049', app(SuburbSearch::class)->search('seaview 5049')->sole()->postcode);
        $this->assertCount(0, app(SuburbSearch::class)->search('s'));
    }

    public function test_suburb_lookup_suggests_and_finds_suburbs(): void
    {
        $lookup = app(SuburbAddressLookup::class);
        $first = $lookup->suggest('Seaview VIC')[0];

        $this->assertSame('Seaview VIC 3999', $first->label);
        $this->assertFalse($first->isStreetAddress());
        $this->assertEquals($first, $lookup->find($first->ref));
        $this->assertNull($lookup->find('suburb:999999'));
        $this->assertNull($lookup->find('gnaf:x'));
    }

    public function test_gnaf_lookup_reads_our_address_index_and_links_the_suburb(): void
    {
        config(['valuation.meilisearch.host' => 'http://meili.test']);
        $doc = ['id' => 'GAVIC1', 'street_address' => '7 Elm Court', 'locality' => 'Seaview', 'state' => 'VIC', 'postcode' => '3999', 'latitude' => -37.8, 'longitude' => 145.1];
        Http::fake([
            'meili.test/indexes/addresses/search' => Http::response(['hits' => [$doc]]),
            'meili.test/indexes/addresses/documents/GAVIC1' => Http::response($doc),
        ]);

        $lookup = app(GnafAddressLookup::class);
        $suggestion = $lookup->suggest('7 elm')[0];

        $this->assertSame('7 Elm Court, Seaview VIC 3999', $suggestion->label);
        $this->assertSame('gnaf:GAVIC1', $suggestion->ref);
        $this->assertSame(Suburb::query()->where('state', 'VIC')->value('id'), $suggestion->suburbId);
        $this->assertSame('7 Elm Court', $lookup->find('gnaf:GAVIC1')?->streetAddress);
    }

    public function test_addressfinder_lookup_parses_completions(): void
    {
        config(['valuation.address.addressfinder.key' => 'k', 'valuation.address.addressfinder.secret' => 's']);
        Http::fake(['api.addressfinder.io/*' => Http::response(['completions' => [
            ['a' => '7 Elm Court, SEAVIEW VIC 3999', 'id' => 'abc'],
            ['a' => 'not an address', 'id' => 'bad'],
        ]])]);

        $lookup = app(AddressfinderLookup::class);
        $results = $lookup->suggest('7 elm court');

        $this->assertCount(1, $results);
        $this->assertSame('7 Elm Court, Seaview VIC 3999', $results[0]->label);
        $this->assertNotNull($results[0]->suburbId);
        $this->assertSame('7 Elm Court', $lookup->find('af:abc')?->streetAddress);
    }

    public function test_falls_back_to_suburbs_when_the_address_provider_fails(): void
    {
        config(['valuation.meilisearch.host' => 'http://meili.test', 'valuation.address.driver' => 'gnaf']);
        Http::fake(['meili.test/*' => Http::response('down', 503)]);

        $lookup = app(AddressLookup::class);
        $this->assertInstanceOf(ResilientAddressLookup::class, $lookup);
        $this->assertSame('gnaf+suburbs', $lookup->name());
        $this->assertSame('Seaview VIC 3999', $lookup->suggest('seaview vic')[0]->label);
    }

    public function test_unconfigured_providers_are_left_out(): void
    {
        config(['valuation.meilisearch.host' => null, 'valuation.address.driver' => 'gnaf', 'valuation.address.fallback' => 'addressfinder']);

        $this->assertSame('suburbs', app(AddressLookup::class)->name());
    }
}
