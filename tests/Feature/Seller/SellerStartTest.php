<?php

namespace Tests\Feature\Seller;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Seller\SellerStart;
use App\Domain\Shared\Consent\Consent;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Domain\Valuation\Models\SuburbMedian;
use App\Models\User;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SellerStartTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSE = 'http://homes.soldly.test';

    private Suburb $suburb;

    protected function setUp(): void
    {
        parent::setUp();
        config(['soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'valuation.estimators' => ['suburb_median'], 'valuation.address.driver' => 'suburbs']);
        $this->seed(StorefrontSeeder::class);
        $this->suburb = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC']);
        SuburbMedian::query()->create(['suburb_id' => $this->suburb->id, 'property_type' => 'house', 'median_price' => 900000, 'period_end' => now()->subMonth()->toDateString(), 'source' => 'Test']);
    }

    private function estimate(string $host = self::HOUSE): PriceEstimate
    {
        $this->post($host.'/estimate', ['address_ref' => 'suburb:'.$this->suburb->id, 'property_type' => 'house', 'bedrooms' => 3, 'bathrooms' => 2]);

        return PriceEstimate::query()->latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function signUp(array $overrides = []): array
    {
        return [
            'name' => 'Kate Seller',
            'email' => 'kate@example.test',
            'password' => 'a-Strong-passw0rd!',
            'password_confirmation' => 'a-Strong-passw0rd!',
            'collection_notice' => '1',
            ...$overrides,
        ];
    }

    public function test_storefront_sign_up_page_shows_the_estimate_that_becomes_the_draft(): void
    {
        $estimate = $this->estimate();

        $this->get(self::HOUSE.'/register?estimate='.$estimate->public_id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('storefront/start')
            ->where('estimate.id', $estimate->public_id)
            ->where('estimate.bedrooms', 3)
            ->where('googleEnabled', false)
            ->where('consentText.marketing', config('consent.marketing.text')));

        $this->get('http://localhost/register')->assertInertia(fn (AssertableInertia $page) => $page->component('auth/register'));
    }

    public function test_an_estimate_from_another_storefront_is_not_shown(): void
    {
        Storefront::query()->create(['name' => 'Other', 'slug' => 'other']);
        $estimate = $this->estimate('http://other.stores.soldly.test');

        $this->get(self::HOUSE.'/register?estimate='.$estimate->public_id)->assertInertia(fn (AssertableInertia $page) => $page->where('estimate', null));
    }

    public function test_sign_up_creates_the_seller_with_their_draft_listing_and_consents(): void
    {
        $estimate = $this->estimate();

        $this->post(self::HOUSE.'/register', $this->signUp(['estimate' => $estimate->public_id, 'marketing' => '1']))
            ->assertRedirect(route('seller.home'));

        $user = User::query()->where('email', 'kate@example.test')->sole();
        $this->assertAuthenticatedAs($user);
        $house = Storefront::query()->where('is_house', true)->sole();
        $this->assertSame($house->id, $user->storefront_id);

        $listing = Listing::acrossAgencies()->where('seller_id', $user->id)->sole();
        $this->assertSame('draft', $listing->status->value);
        $this->assertNull($listing->agency_id);
        $this->assertSame('Seaview', $listing->suburb_name);
        $this->assertSame(3, $listing->bedrooms);
        $this->assertSame(2, $listing->bathrooms);
        $this->assertSame($estimate->id, $listing->price_estimate_id);
        $this->assertSame($user->id, $estimate->refresh()->user_id);

        $this->assertEqualsCanonicalizing(['collection_notice', 'marketing'], Consent::query()->where('user_id', $user->id)->pluck('purpose')->all());
        $this->assertSame(config('consent.collection_notice.version'), Consent::query()->where('purpose', 'collection_notice')->value('wording_version'));
    }

    public function test_marketing_is_opt_in_and_the_collection_notice_is_required(): void
    {
        $this->post(self::HOUSE.'/register', $this->signUp(['collection_notice' => '']))->assertSessionHasErrors('collection_notice');

        $this->post(self::HOUSE.'/register', $this->signUp())->assertRedirect(route('dashboard'));
        $this->assertSame(['collection_notice'], Consent::query()->pluck('purpose')->all());
    }

    public function test_agency_storefront_sign_ups_belong_to_that_agency(): void
    {
        $agency = Agency::factory()->create(['status' => AgencyStatus::Active]);
        Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Northbank', 'slug' => 'northbank']);
        $estimate = $this->estimate('http://northbank.stores.soldly.test');

        $this->post('http://northbank.stores.soldly.test/register', $this->signUp(['estimate' => $estimate->public_id]));

        $this->assertSame($agency->id, Listing::acrossAgencies()->sole()->agency_id);
    }

    public function test_street_addresses_are_split_into_parts(): void
    {
        $start = app(SellerStart::class);

        $this->assertSame([null, '7', 'Elm Court'], $start->splitStreet('7 Elm Court'));
        $this->assertSame(['2', '10', 'Bay Street'], $start->splitStreet('Unit 2, 10 Bay Street'));
        $this->assertSame(['3', '15A', 'Ocean Parade'], $start->splitStreet('3/15A Ocean Parade'));
        $this->assertSame([null, '1-3', 'King Road'], $start->splitStreet('1-3 King Road'));
        $this->assertSame([null, null, 'Lot 12 Hill Road'], $start->splitStreet('Lot 12 Hill Road'));
        $this->assertSame([null, null, null], $start->splitStreet(null));
    }

    public function test_starting_twice_with_the_same_estimate_keeps_one_draft(): void
    {
        $estimate = $this->estimate();
        $user = User::factory()->create();
        $house = Storefront::query()->where('is_house', true)->sole();

        app(SellerStart::class)->begin($user, $estimate, $house);
        app(SellerStart::class)->begin($user, $estimate, $house);

        $this->assertSame(1, Listing::acrossAgencies()->count());
    }

    public function test_a_land_estimate_becomes_a_residential_land_listing(): void
    {
        $estimate = $this->estimate();
        $estimate->forceFill(['property_type' => 'land'])->save();

        $listing = app(SellerStart::class)->begin(User::factory()->create(), $estimate->refresh(), null);

        $this->assertNotNull($listing);
        $this->assertSame('residential_land', $listing->property_type);
        $this->assertSame(PropertyCategory::Land, $listing->category);
    }

    public function test_someone_already_signed_in_starts_their_listing_from_an_estimate(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'street:'.$this->suburb->id.':'.rtrim(strtr(base64_encode('14 Gull Street'), '+/', '-_'), '='), 'property_type' => 'house', 'bedrooms' => 4, 'bathrooms' => 2]);
        $estimate = PriceEstimate::query()->latest('id')->firstOrFail();

        $this->get(self::HOUSE.'/estimate/'.$estimate->public_id)->assertInertia(fn (AssertableInertia $p) => $p->where('startUrl', '/estimate/'.$estimate->public_id.'/start'));
        $this->get(self::HOUSE.'/estimate/'.$estimate->public_id.'/start')->assertRedirectContains('/seller/listings/');
        $listing = Listing::acrossAgencies()->where('seller_id', $user->id)->sole();
        $this->assertSame('14 Gull Street, Seaview VIC 3999', $listing->displayAddress());
    }
}
