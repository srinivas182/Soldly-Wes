<?php

namespace Tests\Feature\Rental;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Billing\Payments;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Seller\Credits\PackageCredit;
use App\Domain\Seller\Credits\PackageCredits;
use App\Domain\Site\MainSiteNav;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 30.8: private landlords rent out their home with a landlord package. */
class PrivateLandlordsTest extends BillingTestCase
{
    private User $landlord;

    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        config(['soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        $this->seed(SellerPackageSeeder::class);
        Notification::fake();
        Storefront::query()->firstOrCreate(['is_house' => true], ['name' => 'SoldSolo Homes', 'slug' => 'house']);
        Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW', 'slug' => 'manly-nsw-2095']);
        $this->landlord = User::factory()->create(['name' => 'Lee Landlord']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour', 'show_on_main_site' => true]);
    }

    private function bought(string $slug = 'landlord-essentials'): PackageCredit
    {
        $order = app(PackageCredits::class)->buy($this->landlord, $slug, ['street_address' => '4 Pine Lane', 'place' => 'Manly NSW 2095']);
        app(Payments::class)->markPaid($order, 'pi_'.$order->id, 'card');

        return PackageCredit::query()->where('order_id', $order->id)->sole();
    }

    /** @param  array<string, mixed>  $attributes */
    private function rental(array $attributes = []): Listing
    {
        return Listing::factory()->create([
            'agency_id' => null, 'seller_id' => User::factory()->create()->id, 'status' => ListingStatus::Active, 'listing_type' => ListingType::Rental,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'street_number' => '4', 'street_name' => 'Pine Lane',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'display_street_address' => true, 'headline' => 'Private rental',
            'bedrooms' => 2, 'bathrooms' => 1, 'car_spaces' => 1, 'rent_per_week' => 700, 'price_min' => null, 'price_max' => null,
            'show_price' => true, 'listed_at' => now(), ...$attributes,
        ]);
    }

    public function test_the_rent_out_privately_page_shows_landlord_packages_only(): void
    {
        $this->assertContains('rent-privately', MainSiteNav::available());

        $this->get('/rent-out-privately')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/rent-privately')
            ->has('packages', 2)
            ->where('packages.0.slug', 'landlord-essentials')
            ->where('packages.0.audience', 'rental')
            ->where('packages.1.highlighted', true));

        // Sale pages never show landlord packages.
        $this->get('/pricing/sell-it-yourself')->assertInertia(fn (AssertableInertia $page) => $page // the seller packages page since Sprint 37.2
            ->where('packages', fn ($packages) => collect($packages)->every(fn ($p) => $p['audience'] === 'sale')));
    }

    public function test_the_buy_page_shows_the_right_set_of_packages(): void
    {
        $this->actingAs($this->landlord)->get('/packages/buy?package=landlord-plus')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rent', true)->has('packages', 2)->where('chosen', 'landlord-plus')->where('agencies', []));
        $this->flushHeaders();
        $this->actingAs($this->landlord)->get('/packages/buy?package=plus')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rent', false)
            ->where('packages', fn ($packages) => collect($packages)->every(fn ($p) => $p['audience'] === 'sale')));
    }

    public function test_a_landlord_package_starts_a_rental_listing(): void
    {
        $credit = $this->bought();

        $this->actingAs($this->landlord)->post("/packages/{$credit->public_id}/use")->assertRedirectContains('/seller/listings/');

        $listing = Listing::acrossAgencies()->sole();
        $this->assertSame(ListingType::Rental, $listing->listing_type);
        $this->assertSame($this->landlord->id, $listing->seller_id);
        $this->assertNull($listing->agency_id);
        $this->assertSame(SellerPackage::query()->where('slug', 'landlord-essentials')->value('id'), $listing->seller_package_id);
        $this->assertNotNull($listing->package_paid_at);
    }

    public function test_landlord_packages_stay_with_landlords(): void
    {
        $credit = $this->bought();
        $user = User::factory()->create();
        $this->agency->memberships()->create(['user_id' => $user->id, 'role' => 'agent', 'status' => 'active', 'joined_at' => now()]);
        $profile = AgentProfile::query()->withoutGlobalScopes()->create([
            'agency_id' => $this->agency->id, 'user_id' => $user->id, 'slug' => 'ag-'.$user->id, 'title' => 'Agent', 'show_on_storefront' => true,
        ]);

        try {
            app(PackageCredits::class)->give($credit, $this->landlord, $profile);
            $this->fail('A landlord package was given to an agent.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('cannot be given to an agent', $e->getMessage());
        }

        $this->expectException(ValidationException::class);
        app(PackageCredits::class)->buy($user, 'landlord-plus', ['street_address' => '4 Pine Lane', 'place' => 'Manly NSW 2095'], null, $this->agency);
    }

    public function test_rent_search_labels_private_landlords_and_filters_them(): void
    {
        $private = $this->rental();
        $agencyRental = $this->rental(['agency_id' => $this->agency->id, 'seller_id' => null, 'headline' => 'Agency rental']);

        $this->get('/rent')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('results.total', 2)
            ->where('results.data', fn ($cards) => collect($cards)->firstWhere('id', $private->public_id)['listed_by'] === 'Private landlord'
                && collect($cards)->firstWhere('id', $agencyRental->public_id)['listed_by'] === 'Harbour Realty'));

        $this->get('/rent?seller=private')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('results.total', 1)->where('results.data.0.id', $private->public_id));
        $this->get('/rent?seller=agency')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('results.total', 1)->where('results.data.0.id', $agencyRental->public_id));
    }

    public function test_a_rental_listing_checks_out_with_landlord_packages_only(): void
    {
        $listing = $this->rental(['seller_id' => $this->landlord->id, 'status' => ListingStatus::Draft, 'listed_at' => null]);

        $this->actingAs($this->landlord)->get("/seller/listings/{$listing->public_id}/package")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('packages', fn ($packages) => collect($packages)->pluck('slug')->sort()->values()->all() === ['landlord-essentials', 'landlord-plus']));
    }
}
