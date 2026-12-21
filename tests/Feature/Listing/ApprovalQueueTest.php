<?php

namespace Tests\Feature\Listing;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Payments;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingApprovals;
use App\Domain\Listing\Review\ListingChecks;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\Notifications\ListingReviewed;
use App\Domain\Listing\Review\Notifications\ListingSubmitted;
use App\Domain\Listing\Review\ReviewStatus;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\PackageTemplates;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

class ApprovalQueueTest extends BillingTestCase
{
    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SellerPackageSeeder::class, PortalSeeder::class]);
        Notification::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->complete()->create([
            'agency_id' => null,
            'seller_id' => $this->seller->id,
            'headline' => 'Light-filled family home near the beach',
            'description' => str_repeat('A lovely home with three bedrooms, two bathrooms and a big garden. ', 3),
            'price_display' => 'Offers over $1.2m',
            'price_min' => 1200000,
            'price_max' => 1300000,
            'bedrooms' => 3,
            'state' => 'WA',
            ...$attributes,
        ]);
    }

    private function paidPackage(Listing $listing, string $slug = 'plus'): void
    {
        $package = SellerPackage::query()->whereNull('storefront_id')->where('slug', $slug)->firstOrFail();
        $order = $this->order([[$package->name, $package->price_cents]], ['listing_id' => $listing->id, 'user_id' => $this->seller->id]);
        $order->items()->update(['seller_package_id' => $package->id]);
        app(Payments::class)->markPaid($order, 'pi_'.$listing->id, 'card');
    }

    public function test_paying_puts_the_listing_in_soldlys_queue_and_tells_the_team(): void
    {
        $listing = $this->listing();
        $this->travelTo(Carbon::parse('2026-12-11 15:00', 'Australia/Sydney')); // a Friday afternoon

        $this->paidPackage($listing);

        $this->assertSame(ListingStatus::PendingApproval, $listing->refresh()->status);
        $review = ListingReview::query()->sole();
        $this->assertNull($review->agency_id);
        $this->assertSame(ReviewStatus::Pending, $review->status);
        $this->assertSame('2026-12-14 15:00', $review->due_at->timezone('Australia/Sydney')->format('Y-m-d H:i')); // Monday
        Notification::assertSentTo(new AnonymousNotifiable, ListingSubmitted::class, fn (ListingSubmitted $n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === config('soldly.contact.enquiries_email') && ! $n->overdue);

        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listings.0.review.status', 'pending')
            ->where('listings.0.canSubmit', false));

        // Sprint 51.1: HQ's queue says why HQ approves it, with the buyer page to look at.
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/approvals')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pending.0.approver', fn (string $t) => str_contains($t, 'approves this: the seller bought the Plus package on '))
            ->where('pending.0.preview_url', "/admin/listings/{$listing->public_id}/preview?frame=1"));
        $this->actingAs($admin)->get("/admin/listings/{$listing->public_id}/preview?frame=1")->assertOk();
    }

    public function test_pre_checks_flag_what_the_approver_should_look_at(): void
    {
        $estimate = PriceEstimate::query()->forceCreate(['low' => 600000, 'high' => 700000, 'street_address' => '12 Harbour St', 'address_label' => '12 Harbour St', 'property_type' => 'house', 'cache_key' => 'k', 'expires_at' => now()->addWeek()]);
        $other = Listing::factory()->create(['agency_id' => null, 'status' => ListingStatus::Active, 'street_number' => '12', 'street_name' => 'Harbour St', 'postcode' => '2095', 'unit_number' => null]);
        $listing = $this->listing([
            'street_number' => '12', 'street_name' => 'harbour st', 'postcode' => '2095', 'unit_number' => null, 'state' => 'VIC',
            'headline' => 'Call 0412 345 678 today',
            'description' => 'Short. Email me at kate@example.com or see www.example.com',
            'price_estimate_id' => $estimate->id,
        ]);
        $listing->media()->where('type', 'photo')->delete(); // no photos yet

        $checks = collect(app(ListingChecks::class)->run($listing))->keyBy('key');

        $this->assertFalse($checks['details']['passed']);
        $this->assertSame('Missing: description', $checks['details']['detail']);
        $this->assertFalse($checks['photos']['passed']);
        $this->assertFalse($checks['price']['passed']);
        $this->assertStringContainsString('92% apart', (string) $checks['price']['detail']);
        $this->assertFalse($checks['duplicate']['passed']);
        $this->assertStringContainsString($other->displayAddress(), (string) $checks['duplicate']['detail']);
        $this->assertFalse($checks['disclosure']['passed']);
        $this->assertStringContainsString('Section 32', (string) $checks['disclosure']['detail']);
        $this->assertSame('Found: phone number, email address, web link', $checks['contact']['detail']);

        $clean = collect(app(ListingChecks::class)->run($this->listing(['street_name' => 'Quiet Lane'])))->keyBy('key');
        $this->assertTrue($clean['details']['passed']);
        $this->assertTrue($clean['contact']['passed']);
        $this->assertTrue($clean['disclosure']['passed']); // WA
        $this->assertTrue($clean['price']['passed']); // nothing to compare
    }

    public function test_the_team_approves_with_edits_and_the_seller_is_told(): void
    {
        $listing = $this->listing();
        $this->paidPackage($listing);
        $review = ListingReview::query()->sole();
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->get('/admin/approvals')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/approvals')
            ->where('area', 'admin')
            ->has('pending', 1)
            ->where('pending.0.listing.package', 'Plus')
            ->has('pending.0.checks', 7));

        $this->actingAs($admin)->post("/admin/approvals/{$review->id}/approve", ['headline' => 'Edited headline', 'portals' => ['rea']])->assertSessionHasNoErrors();

        $listing->refresh();
        $this->assertSame(ListingStatus::Active, $listing->status);
        $this->assertSame('Edited headline', $listing->headline);
        $this->assertNotNull($listing->listed_at);
        $review->refresh();
        $this->assertSame(ReviewStatus::Approved, $review->status);
        $this->assertSame(['rea'], $review->portals);
        $this->assertSame($admin->id, $review->reviewed_by);
        Notification::assertSentTo($this->seller, ListingReviewed::class, fn (ListingReviewed $n) => $n->review->status === ReviewStatus::Approved);

        $this->actingAs($admin)->post("/admin/approvals/{$review->id}/approve")->assertSessionHasErrors('review'); // only once
    }

    public function test_sending_back_needs_a_reason_and_the_seller_can_submit_again(): void
    {
        $listing = $this->listing();
        $this->paidPackage($listing);
        $review = ListingReview::query()->sole();
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->post("/admin/approvals/{$review->id}/send-back", ['reason' => 'no'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/admin/approvals/{$review->id}/send-back", ['reason' => 'Please add five photos and a floor plan.'])->assertSessionHasNoErrors();

        $this->assertSame(ListingStatus::Draft, $listing->refresh()->status);
        Notification::assertSentTo($this->seller, ListingReviewed::class, fn (ListingReviewed $n) => $n->review->status === ReviewStatus::ChangesRequested);
        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listings.0.review.status', 'changes_requested')
            ->where('listings.0.review.reason', 'Please add five photos and a floor plan.')
            ->where('listings.0.canSubmit', true));

        // The seller fixes the listing in the studio, then sends it again.
        $this->actingAs($this->seller)->patchJson('/seller/listings/'.$listing->public_id, ['headline' => 'Updated after feedback'])->assertOk();
        $this->assertSame('Updated after feedback', $listing->refresh()->headline);

        $this->actingAs($this->seller)->post('/seller/listings/'.$listing->public_id.'/submit')->assertSessionHasNoErrors();
        $this->assertSame(ListingStatus::PendingApproval, $listing->refresh()->status);
        $this->assertSame(1, ListingReview::query()->pending()->count());
        $this->actingAs($this->seller)->post('/seller/listings/'.$listing->public_id.'/submit')->assertSessionHasErrors('listing'); // already waiting
    }

    public function test_listings_need_a_package_before_they_can_be_submitted(): void
    {
        $listing = $this->listing();
        $this->actingAs($this->seller)->post('/seller/listings/'.$listing->public_id.'/submit')
            ->assertSessionHasErrors(['listing' => 'Choose a package before submitting your listing.']);
        $this->assertSame(0, ListingReview::query()->count());
    }

    public function test_agency_storefront_listings_go_to_the_agencys_own_queue(): void
    {
        $agency = Agency::factory()->create();
        $storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        app(PackageTemplates::class)->copyTo($storefront);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $listing = $this->listing(['agency_id' => $agency->id]);

        app(ListingApprovals::class)->submit(tap($listing)->forceFill(['seller_package_id' => $storefront->ownPackages()->where('slug', 'plus')->value('id')])->save() ? $listing : $listing, $this->seller);
        $review = ListingReview::query()->sole();
        $this->assertSame($agency->id, $review->agency_id);
        Notification::assertSentTo($principal, ListingSubmitted::class);
        Notification::assertNotSentTo($agent, ListingSubmitted::class);

        // SoldSolo's queue does not show it; another agency cannot touch it.
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/approvals')->assertInertia(fn (AssertableInertia $page) => $page->has('pending', 0));
        $otherAgency = Agency::factory()->create();
        $otherPrincipal = User::factory()->memberOf($otherAgency, AgencyRole::Principal)->create();
        $this->actingAs($otherPrincipal)->post("/agency/approvals/{$review->id}/approve")->assertNotFound();
        $this->actingAs($agent)->get('/agency/approvals')->assertForbidden();

        $this->actingAs($principal)->get('/agency/approvals')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('area', 'agency')
            ->has('pending', 1)
            ->has('agents', 2)
            // Sprint 51.1: who approves and why, and the buyer page to look at before deciding.
            ->where('pending.0.approver', $agency->name.' approves this: the seller bought the Plus package on '.$agency->name.'’s website.')
            ->where('pending.0.preview_url', "/agency/listings/{$listing->public_id}/preview?frame=1"));
        $this->actingAs($principal)->get("/agency/listings/{$listing->public_id}/preview?frame=1")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/property')->where('preview.mode', 'frame'));
        $this->actingAs($principal)->post("/agency/approvals/{$review->id}/approve", ['contact_agent_id' => $otherPrincipal->id])->assertSessionHasErrors('contact_agent_id');
        $this->actingAs($principal)->post("/agency/approvals/{$review->id}/approve", ['contact_agent_id' => $agent->id])->assertSessionHasNoErrors();

        $this->assertSame($agent->id, $listing->refresh()->lead_agent_id);
        $this->assertSame(ListingStatus::Active, $listing->status);
    }

    public function test_approvers_are_reminded_once_when_a_review_is_overdue(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 10:00', 'Australia/Sydney')); // Monday
        $this->paidPackage($this->listing());

        $this->travelTo(Carbon::parse('2026-12-15 09:00', 'Australia/Sydney'));
        $this->artisan('soldly:reviews:remind')->assertSuccessful();
        Notification::assertSentToTimes(new AnonymousNotifiable, ListingSubmitted::class, 1);

        $this->travelTo(Carbon::parse('2026-12-15 11:00', 'Australia/Sydney'));
        $this->artisan('soldly:reviews:remind')->assertSuccessful();
        $this->artisan('soldly:reviews:remind')->assertSuccessful();
        Notification::assertSentTo(new AnonymousNotifiable, ListingSubmitted::class, fn (ListingSubmitted $n) => $n->overdue);
        Notification::assertSentToTimes(new AnonymousNotifiable, ListingSubmitted::class, 2);
        $this->assertTrue(ListingReview::query()->sole()->isOverdue());
    }

    public function test_upgrading_a_package_does_not_resubmit(): void
    {
        $listing = $this->listing();
        $this->paidPackage($listing, 'essentials');
        $this->paidPackage($listing->refresh(), 'plus');

        $this->assertSame(1, ListingReview::query()->count());
        $this->assertSame(2, Order::query()->count());
    }

    /** Sprint 51.2 (owner 21 Dec 2026): nothing is sent for approval until it is complete, and each gap says how to fix it. */
    public function test_a_listing_is_sent_only_when_complete(): void
    {
        $listing = $this->listing(['property_type' => 'house', 'category' => 'residential']);
        $listing->media()->where('type', 'floor_plan')->delete();
        $listing->media()->where('type', 'photo')->where('position', '>', 3)->delete();
        $listing->media()->where('is_hero', true)->update(['width' => 900, 'height' => 1200]);

        $needed = collect(app(ListingChecks::class)->stillNeeded($listing))->keyBy('key');
        $this->assertSame(['photos', 'cover', 'floor_plan'], $needed->keys()->all());
        $this->assertSame('Add at least 4 photos (3 so far). The page shows 5 at the top.', $needed['photos']['fix']);
        $this->assertSame('photos', $needed['floor_plan']['step']);
        $this->assertSame('Still to add: photos, cover photo, floor plan.', app(ListingChecks::class)->stillNeededText($listing));

        $this->actingAs($this->seller)->post('/seller/listings/'.$listing->public_id.'/submit')->assertSessionHasErrors(['listing' => 'Still to add: photos, cover photo, floor plan.']);
        $this->assertSame(ListingStatus::Draft, $listing->refresh()->status);

        // Land and rentals don't need a floor plan.
        $land = $this->listing(['property_type' => 'residential_land', 'category' => 'land', 'land_area' => 600]);
        $land->media()->where('type', 'floor_plan')->delete();
        $this->assertSame([], app(ListingChecks::class)->stillNeeded($land));
    }
}
