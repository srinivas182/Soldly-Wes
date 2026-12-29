<?php

namespace Tests\Feature\Hq;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 69.6: HQ's Sellers list, one seller's whole story, and the Assisted sellers page. */
class PrivateSellerPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
    }

    private function support(): User
    {
        return User::factory()->withTwoFactor()->create(['platform_role' => PlatformRole::Support]);
    }

    private function match(string $name, string $email, int $accepted, bool $due): AppraisalMatch
    {
        $suburb = Suburb::query()->firstOrCreate(['name' => 'Manly', 'state' => 'NSW'], Suburb::factory()->raw(['name' => 'Manly', 'state' => 'NSW']));

        return AppraisalMatch::query()->create(['suburb_id' => $suburb->id, 'name' => $name, 'email' => $email, 'address' => '1 Ocean St',
            'property_type' => 'house', 'timing' => 'In the next 3 months', 'status' => 'open', 'accepted_count' => $accepted,
            'due_at' => $due ? now()->subHour() : now()->addHours(3), 'closes_at' => now()->addDays(7)]);
    }

    public function test_the_sellers_list_shows_private_sellers_only_with_their_latest_listing_and_payments(): void
    {
        $kim = User::factory()->create(['name' => 'Kim Park', 'email' => 'kim@example.test']);
        Listing::factory()->create(['agency_id' => null, 'seller_id' => $kim->id, 'status' => ListingStatus::Active]);
        Order::query()->create(['kind' => OrderKind::SellerPackage, 'user_id' => $kim->id, 'buyer_name' => 'Kim', 'buyer_email' => $kim->email,
            'subtotal_cents' => 69500, 'gst_cents' => 6950, 'total_cents' => 76450, 'status' => OrderStatus::Paid]);
        $agencySeller = User::factory()->create(['name' => 'Agency Vendor']);
        Listing::factory()->create(['agency_id' => Agency::factory(), 'seller_id' => $agencySeller->id]); // an agency's seller: not HQ's

        $this->actingAs($this->support())->get('/admin/private-selling/sellers')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/private-sellers')
            ->where('sellers.total', 1)
            ->where('sellers.data.0.name', 'Kim Park')
            ->where('sellers.data.0.latest.status', 'For sale')
            ->where('sellers.data.0.paid_cents', 76450));

        $this->actingAs($this->support())->get('/admin/private-selling/sellers?q=nobody')->assertInertia(fn (AssertableInertia $page) => $page->where('sellers.total', 0));
        $this->actingAs($this->support())->get('/admin/private-selling/sellers?stage=sold')->assertInertia(fn (AssertableInertia $page) => $page->where('sellers.total', 0));
        $this->actingAs($this->support())->get('/admin/private-selling/sellers?stage=nonsense')->assertInertia(fn (AssertableInertia $page) => $page->where('filters.stage', ''));
    }

    public function test_a_sellers_page_tells_the_whole_story_and_agency_sellers_stay_private(): void
    {
        $kim = User::factory()->create(['name' => 'Kim Park', 'email' => 'kim@example.test']);
        Listing::factory()->create(['agency_id' => null, 'seller_id' => $kim->id, 'status' => ListingStatus::PendingApproval]);
        $match = $this->match('Kim Park', 'kim@example.test', 1, true);
        $agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        AppraisalMatchAgent::query()->create(['appraisal_match_id' => $match->id, 'agency_id' => $agency->id, 'user_id' => User::factory()->create()->id, 'status' => 'accepted', 'answered_at' => now()]);
        PartnerEnquiry::query()->create(['type' => EnquiryType::Seller, 'name' => 'Kim Park', 'email' => 'kim@example.test', 'message' => 'When does my listing go live?']);

        $this->actingAs($this->support())->get("/admin/private-selling/sellers/{$kim->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/private-seller')
            ->where('seller.name', 'Kim Park')
            ->where('listings.0.status', 'Awaiting approval')
            ->where('assisted.0.agencies', ['Harbour Realty'])
            ->where('questions.0.message', 'When does my listing go live?'));

        $agencySeller = User::factory()->create();
        Listing::factory()->create(['agency_id' => Agency::factory(), 'seller_id' => $agencySeller->id]);
        $this->actingAs($this->support())->get("/admin/private-selling/sellers/{$agencySeller->id}")->assertNotFound();
    }

    public function test_assisted_sellers_filter_by_where_they_are(): void
    {
        $this->match('Nobody Yet', 'n@example.test', 0, true);
        $this->match('Still Waiting', 'w@example.test', 0, false);
        $this->match('Connected', 'c@example.test', 1, true);

        $this->actingAs($this->support())->get('/admin/private-selling/assisted')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/assisted-sellers')
            ->where('requests.total', 3)
            ->where('counts', ['nobody' => 1, 'waiting' => 1, 'connected' => 1]));
        $this->actingAs($this->support())->get('/admin/private-selling/assisted?show=nobody')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('requests.total', 1)->where('requests.data.0.name', 'Nobody Yet')->where('requests.data.0.status', 'No agency yet'));
        $this->actingAs($this->support())->get('/admin/private-selling/assisted?show=connected&q=Conn')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('requests.total', 1)->where('requests.data.0.status', 'Agency connected'));
    }

    public function test_only_hq_staff_open_these_pages(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/private-selling/sellers')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/private-selling/assisted')->assertForbidden();
    }
}
