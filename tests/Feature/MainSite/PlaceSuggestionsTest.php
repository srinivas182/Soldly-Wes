<?php

namespace Tests\Feature\MainSite;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\PlaceQuery;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 29.4: suburb and address suggestions on the main site, and what a suburb box means. */
class PlaceSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW', 'slug' => 'manly-nsw-2095']);
        Suburb::query()->create(['name' => 'Manly', 'postcode' => '4179', 'state' => 'QLD', 'slug' => 'manly-qld-4179']);
    }

    public function test_the_main_site_suggests_suburbs_and_storefronts_still_do(): void
    {
        $this->getJson('http://localhost/suggest/suburbs?q=manl')->assertOk()->assertJsonCount(2, 'data')->assertJsonFragment(['label' => 'Manly NSW 2095']);
        $this->getJson('http://homes.soldly.test/suburb-suggestions?q=manl')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('http://localhost/suggest/addresses?q=1')->assertOk()->assertExactJson(['data' => []]);
        $this->getJson('http://homes.soldly.test/address-suggestions?q=1')->assertOk();
    }

    public function test_a_suburb_box_reads_names_postcodes_and_picked_suggestions(): void
    {
        $this->assertSame(['name' => 'Manly', 'postcode' => '2095'], PlaceQuery::parse('Manly NSW 2095'));
        $this->assertSame(['name' => 'manly', 'postcode' => null], PlaceQuery::parse(' manly ')); // matching ignores case
        $this->assertSame(['name' => '', 'postcode' => '2095'], PlaceQuery::parse('2095'));
        $this->assertSame(['name' => 'Port Macquarie', 'postcode' => '2444'], PlaceQuery::parse('Port Macquarie, NSW 2444'));
        $this->assertSame('%50!%!_off%', PlaceQuery::like('50%_off'));
        $this->assertNull(PlaceQuery::like(''));
    }
}
