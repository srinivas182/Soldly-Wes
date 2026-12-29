<?php

namespace Tests\Feature\Hq;

use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Domain\Seller\HqPrivateSelling;
use App\Domain\Seller\PrivateSelling;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 69.5 (owner, 29 Dec 2026): HQ's private selling desk, its menu and the switch that opens private selling. */
class PrivateSellingDeskTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.hq_private_sales' => false]);
    }

    private function support(): User
    {
        return User::factory()->withTwoFactor()->create(['platform_role' => PlatformRole::Support]);
    }

    private function seed_desk(): void
    {
        $suburb = Suburb::factory()->create(['name' => 'Manly', 'state' => 'NSW']);
        Listing::factory()->count(2)->create(['agency_id' => null, 'status' => ListingStatus::PendingApproval]);
        $live = Listing::factory()->create(['agency_id' => null, 'status' => ListingStatus::Active]);
        Listing::factory()->create(['agency_id' => Agency::factory(), 'status' => ListingStatus::PendingApproval]); // an agency's: not HQ's work
        AppraisalMatch::query()->create(['suburb_id' => $suburb->id, 'name' => 'Kim Park', 'email' => 'kim@example.test', 'address' => '1 Ocean St',
            'property_type' => 'house', 'timing' => 'In the next 3 months', 'status' => 'open', 'accepted_count' => 0, 'due_at' => now()->subHour(), 'closes_at' => now()->addDays(7)]);
        AppraisalMatch::query()->create(['suburb_id' => $suburb->id, 'name' => 'Grace Lee', 'email' => 'grace@example.test', 'address' => '2 Ocean St',
            'status' => 'open', 'accepted_count' => 1, 'due_at' => now()->subHour(), 'closes_at' => now()->addDays(7)]);
        PartnerEnquiry::query()->create(['type' => EnquiryType::Seller, 'name' => 'Helen Wu', 'email' => 'helen@example.test', 'message' => 'How long until my listing is on realestate.com.au?']);
        PartnerEnquiry::query()->create(['type' => EnquiryType::General, 'name' => 'Agency', 'email' => 'a@example.test', 'message' => 'Not a seller']);
        Enquiry::query()->create(['listing_id' => $live->id, 'source' => EnquirySource::Storefront, 'status' => EnquiryStatus::New, 'name' => 'Buyer', 'email' => 'b@example.test',
            'message' => 'Still available?', 'received_at' => now()->subHours(30)]);
    }

    public function test_the_desk_shows_what_waits_for_hq_and_the_menu_counts_each_page(): void
    {
        $this->seed_desk();

        $this->actingAs($this->support())->get('/admin/private-selling')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/private-selling')
            ->where('open', false)
            ->where('canSwitch', false)
            ->where('counts.awaiting', 2)
            ->where('counts.live', 1)
            ->where('counts.nobody_yet', 1)
            ->where('counts.questions', 1)
            ->where('counts.unanswered', 1)
            ->where('needs.0.label', '2 listings wait for HQ to check before going live')
            ->where('assisted.0.status', 'Agency connected')
            ->where('assisted.1.status', 'No agency yet')
            ->where('questions.0.name', 'Helen Wu')
            ->where('menuCounts.privateListings', 2)
            ->where('menuCounts.privateAssisted', 1)
            ->where('menuCounts.privateQuestions', 1)
            ->where('menuCounts.privateFollowUp', 1));
        $this->assertSame(['privateListings' => 2, 'privateAssisted' => 1, 'privateQuestions' => 1, 'privateFollowUp' => 1, 'privatePortals' => 0], app(HqPrivateSelling::class)->menuCounts());
    }

    public function test_only_a_super_admin_with_a_confirmed_password_opens_private_selling_and_the_site_follows(): void
    {
        $this->actingAs($this->support())->put('/admin/private-selling/open', ['open' => true])->assertForbidden();

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/private-selling')->assertInertia(fn (AssertableInertia $page) => $page->where('canSwitch', true));
        $this->actingAs($admin)->put('/admin/private-selling/open', ['open' => true])->assertRedirect(); // asks for the password first
        $this->assertFalse(app(PrivateSelling::class)->open());

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->put('/admin/private-selling/open', ['open' => true])
            ->assertSessionHas('status', 'private-selling-opened');
        $this->assertTrue(app(PrivateSelling::class)->open());
        $this->assertDatabaseHas('audit_logs', ['event' => 'private_selling.opened']);
        auth()->logout();
        $this->get('/pricing?for=sellers')->assertInertia(fn (AssertableInertia $page) => $page->where('audience', 'sellers')->where('sellersOpen', true));

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->put('/admin/private-selling/open', ['open' => false]);
        $this->assertFalse(app(PrivateSelling::class)->open(), 'HQ’s choice wins over the server setting.');
        config(['soldly.hq_private_sales' => true]);
        $this->assertFalse(app(PrivateSelling::class)->open());
    }

    public function test_home_owners_questions_from_the_contact_page_go_to_the_desk(): void
    {
        $this->post('/enquiries', ['type' => 'seller', 'name' => 'Mark Evans', 'email' => 'mark@example.test', 'message' => 'Do I need a conveyancer before I list?'])
            ->assertSessionHasNoErrors();
        $this->assertSame(EnquiryType::Seller, PartnerEnquiry::query()->sole()->type);
        $this->assertSame(1, app(HqPrivateSelling::class)->menuCounts()['privateQuestions']);
    }

    public function test_the_menu_pages_open_the_work_filtered_to_private_sellers(): void
    {
        $this->actingAs($this->support())->get('/admin/private-selling/listings')->assertRedirect('/admin/listings?owner=private&status=pending_approval');
        $this->actingAs($this->support())->get('/admin/private-selling/questions')->assertRedirect('/admin/enquiries?type=seller');
    }
}
