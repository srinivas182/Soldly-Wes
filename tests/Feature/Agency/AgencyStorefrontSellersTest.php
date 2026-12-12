<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 23.1: private sellers on the agency's storefront are listed under Listings (AO-01), and the
 * dashboard's reply count matches the Inbox (AO-02).
 */
class AgencyStorefrontSellersTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->agency = Agency::factory()->create(['name' => 'Northbank Property', 'status' => AgencyStatus::Active]);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Reid']);
    }

    public function test_listings_show_the_agencys_storefront_sellers_separately(): void
    {
        $seller = User::factory()->create(['name' => 'Rachel Adams']);
        $own = Listing::factory()->active()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->agent->id, 'street_name' => 'Bay Road']);
        $live = Listing::factory()->active()->create(['agency_id' => $this->agency->id, 'seller_id' => $seller->id, 'street_name' => 'Pelican Parade']);
        $waiting = Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => $seller->id, 'status' => ListingStatus::PendingApproval, 'street_name' => 'Heron Close']);
        // Another agency's seller and a seller on SoldSolo's own storefront are not shown.
        Listing::factory()->active()->create(['agency_id' => Agency::factory()->create()->id, 'seller_id' => User::factory()->create()->id]);
        Listing::factory()->active()->create(['agency_id' => null, 'seller_id' => User::factory()->create()->id]);

        $this->actingAs($this->principal)->get('/agency/listings')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('pipeline/listings')
            ->has('listings', 1)->where('listings.0.id', $own->public_id)
            ->has('sellers', 2)
            ->where('sellers.0.id', $waiting->public_id)->where('sellers.0.waiting', true)->where('sellers.0.seller', 'Rachel Adams')
            ->where('sellers.1.id', $live->public_id)->where('sellers.1.waiting', false));

        // Agents see only their own listings, not the storefront sellers.
        $this->actingAs($this->agent)->get('/agent/listings')->assertInertia(fn (AssertableInertia $p) => $p->has('listings', 1)->has('sellers', 0));
    }

    public function test_the_dashboard_counts_what_the_inbox_shows_as_needing_a_reply(): void
    {
        $seller = User::factory()->create();
        $own = Listing::factory()->active()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->agent->id]);
        $sellers = Listing::factory()->active()->create(['agency_id' => $this->agency->id, 'seller_id' => $seller->id]);
        $enquiries = app(ListingEnquiries::class);
        $enquiries->receive($own, ['name' => 'Mia Thompson', 'email' => 'mia@example.com', 'message' => 'Is it still available?']);
        // The seller answers this one themselves: it is in their inbox, not the agency's.
        $enquiries->receive($sellers, ['name' => 'Leo Park', 'email' => 'leo@example.com', 'message' => 'Strata fees?']);
        $enquiries->receive($sellers, ['name' => 'Ava Kim', 'email' => 'ava@example.com', 'message' => 'Inspection times?']);

        $this->actingAs($this->principal)->get('/agency')->assertInertia(fn (AssertableInertia $p) => $p->where('stats.newEnquiries', 1));
        $this->get('/agency/inbox')->assertInertia(fn (AssertableInertia $p) => $p->where('counts.open', 1));
        // The sellers' enquiries are counted against their listings instead.
        $this->get('/agency/listings')->assertInertia(fn (AssertableInertia $p) => $p->where('sellers.0.enquiries', 2));
    }

    public function test_staff_see_storefront_sellers_as_private_sellers(): void
    {
        $seller = User::factory()->create(['name' => 'Rachel Adams']);
        Listing::factory()->active()->create(['agency_id' => $this->agency->id, 'seller_id' => $seller->id]);
        Listing::factory()->active()->create(['agency_id' => $this->agency->id]);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->get('/admin/listings?owner=private')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('counts.private', 1)->has('listings.data', 1)
            ->where('listings.data.0.owner', "Private seller: Rachel Adams (on Northbank Property's storefront)")
            ->where('listings.data.0.private', true));
        $this->get('/admin/listings?owner=agency')->assertInertia(fn (AssertableInertia $p) => $p->has('listings.data', 1)->where('listings.data.0.owner', 'Northbank Property'));
    }
}
