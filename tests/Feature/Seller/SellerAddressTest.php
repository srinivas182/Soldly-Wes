<?php

namespace Tests\Feature\Seller;

use App\Domain\Geo\Address\SuburbAddressLookup;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 26.1: a seller can always give their street address.
 */
class SellerAddressTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_suburb_lookup_keeps_a_typed_street_address(): void
    {
        $seaview = Suburb::factory()->create(['name' => 'Seaview', 'state' => 'QLD', 'postcode' => '4561']);
        $lookup = app(SuburbAddressLookup::class);

        $found = $lookup->suggest('14 gull street, Seaview');
        $this->assertCount(1, $found);
        $this->assertSame('14 Gull Street, Seaview QLD 4561', $found[0]->label);
        $this->assertSame('14 Gull Street', $lookup->find($found[0]->ref)?->streetAddress);
        $this->assertSame($seaview->id, $lookup->find($found[0]->ref)?->suburbId);

        $this->assertSame(['2/14 Gull St', 'Seaview'], SuburbAddressLookup::split('2/14 gull st Seaview'));
        $this->assertSame([null, 'Seaview'], SuburbAddressLookup::split('Seaview'));
        $this->assertSame('Seaview QLD 4561', $lookup->suggest('Seaview')[0]->label);
        $this->assertNull($lookup->find('street:'.$seaview->id.':'.base64_encode('<script>')));
    }

    public function test_sellers_add_the_street_address_in_listing_studio(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $seller = User::factory()->create();
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id, 'status' => ListingStatus::Draft,
            'unit_number' => null, 'street_number' => null, 'street_name' => null, 'suburb_name' => 'Seaview', 'state' => 'QLD', 'postcode' => '4561']);

        $this->actingAs($seller)->get("/seller/listings/{$listing->public_id}/edit")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('listing.sections.0.fields', fn ($f) => collect($f)->pluck('key')->intersect(['unit_number', 'street_number', 'street_name'])->count() === 3));
        $this->patchJson("/seller/listings/{$listing->public_id}", ['street_number' => '14', 'street_name' => 'Gull Street'])->assertOk();
        $this->assertSame('14 Gull Street, Seaview QLD 4561', $listing->refresh()->displayAddress());
        $this->patchJson("/seller/listings/{$listing->public_id}", ['street_name' => '<b>x</b>'])->assertUnprocessable();
    }
}
