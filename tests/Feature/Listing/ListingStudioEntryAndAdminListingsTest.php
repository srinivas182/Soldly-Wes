<?php

namespace Tests\Feature\Listing;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 21.1: the two menu items that said "Soon". Listing Studio for sellers, and Listings for
 * SoldSolo staff.
 */
class ListingStudioEntryAndAdminListingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
    }

    public function test_a_seller_with_one_listing_goes_straight_to_it(): void
    {
        $seller = User::factory()->create();
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id, 'status' => ListingStatus::Draft->value]);
        Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id, 'status' => ListingStatus::Sold->value]);

        $this->actingAs($seller)->get('/seller/studio')->assertRedirect('/seller/listings/'.$listing->public_id.'/edit');
        // "Show all" still lists both, and only the open one can be edited.
        $this->get('/seller/studio?all=1')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('areas/seller/studio')
            ->has('listings', 2)->where('listings.0.editable', false)->where('listings.1.editable', true));
    }

    public function test_a_seller_with_several_listings_chooses_and_one_with_none_is_shown_how_to_start(): void
    {
        $seller = User::factory()->create();
        Listing::factory()->count(2)->create(['agency_id' => null, 'seller_id' => $seller->id, 'status' => ListingStatus::Active->value]);
        $this->actingAs($seller)->get('/seller/studio')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('listings', 2));

        // A seller only sees their own listings.
        $other = User::factory()->create();
        Listing::factory()->create(['agency_id' => null, 'seller_id' => $other->id, 'status' => ListingStatus::Draft->value]);
        $this->actingAs($other)->get('/seller/studio')->assertRedirect();
    }

    public function test_staff_see_soldsolos_own_listings_and_can_filter(): void
    {
        $agency = Agency::factory()->create(['name' => 'Harbour Homes']);
        $seller = User::factory()->create(['name' => 'Olivia Chen']);
        Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id, 'status' => ListingStatus::Active->value, 'state' => 'WA', 'suburb_name' => 'Dunsborough', 'street_name' => 'Banksia Crescent']);
        Listing::factory()->create(['agency_id' => $agency->id, 'status' => ListingStatus::Draft->value, 'state' => 'NSW', 'suburb_name' => 'Newtown']);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        // Sprint 51.1 (SaaS): HQ sees SoldSolo's own private sales, never an agency's listings.
        $this->actingAs($admin)->get('/admin/listings')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('admin/listings')
            ->where('counts.all', 1)->where('counts.live', 1)->where('counts.private', 1)->has('listings.data', 1)
            ->where('listings.data.0.owner', 'Private seller: Olivia Chen')->where('listings.data.0.private', true));
        $this->get('/admin/listings?status=draft')->assertInertia(fn (AssertableInertia $p) => $p->has('listings.data', 0));
        $this->get('/admin/listings?q=banksia')->assertInertia(fn (AssertableInertia $p) => $p->has('listings.data', 1));
        $this->get('/admin/listings?state=WA')->assertInertia(fn (AssertableInertia $p) => $p->where('listings.data.0.state', 'WA'));
        $this->get('/admin/listings?state=NSW')->assertInertia(fn (AssertableInertia $p) => $p->has('listings.data', 0)); // the agency's, not shown
        $this->get('/admin/listings?status=live')->assertInertia(fn (AssertableInertia $p) => $p->has('listings.data', 1));
        $this->get('/admin/listings?status=nonsense')->assertSessionHasErrors('status');

        $this->actingAs(User::factory()->create())->get('/admin/listings')->assertForbidden();
    }
}
