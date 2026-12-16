<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Inspection\InspectionSlots;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Offer\Notifications\OfferReceived;
use App\Domain\Offer\Offers;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 15C.3: the listing runs the way its package promises. */
class PackageFollowsListingTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $agent;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->agency = Agency::factory()->create(['seller_manages_inspections' => true]);
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $this->seller = User::factory()->create(['name' => 'Kate Seller']);
    }

    /** @param  list<string>|null  $jobs */
    private function listing(string $level, ?array $jobs = null): Listing
    {
        $storefront = Storefront::query()->firstOrCreate(['agency_id' => $this->agency->id], ['name' => 'Geelong Sell', 'slug' => 'geelong']);
        $package = SellerPackage::query()->create(['storefront_id' => $storefront->id, 'slug' => 'p'.uniqid(), 'name' => 'Helping Hand', 'summary' => 'x',
            'price_cents' => 195000, 'billing_note' => 'Until sold', 'features' => ['A'], 'service_level' => $level, 'agent_jobs' => $jobs]);

        return Listing::factory()->for($this->agency)->create(['seller_id' => $this->seller->id, 'lead_agent_id' => $this->agent->id, 'status' => ListingStatus::Active,
            'listed_at' => now()->subDay(), 'seller_package_id' => $package->id]);
    }

    public function test_the_agency_runs_inspection_times_when_the_agent_hosts_them(): void
    {
        $slots = app(InspectionSlots::class);
        $this->assertFalse($slots->sellerManages($this->listing('assisted', ['open_homes'])));
        $this->assertFalse($slots->sellerManages($this->listing('full')));
        $this->assertTrue($slots->sellerManages($this->listing('assisted', ['photos'])));
        $this->assertTrue($slots->sellerManages($this->listing('diy')));

        $own = $this->listing('full');
        $own->forceFill(['seller_manages_inspections' => true])->save(); // the agency's choice on a listing still wins
        $this->assertTrue($slots->sellerManages($own));
    }

    public function test_the_agent_hears_about_offers_when_they_negotiate(): void
    {
        Notification::fake();
        $terms = ['price' => 910000, 'deposit_percent' => 10.0, 'settlement_days' => 42];
        app(Offers::class)->submit($this->listing('assisted', ['negotiate']), $terms, ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test'], 'web', mobileVerified: true);
        Notification::assertSentTo($this->agent, OfferReceived::class);

        Notification::fake();
        app(Offers::class)->submit($this->listing('assisted', ['photos']), $terms, ['name' => 'Ben Buyer', 'email' => 'ben@buyer.test'], 'web', mobileVerified: true);
        Notification::assertNotSentTo($this->agent, OfferReceived::class);
    }

    public function test_the_agent_ticks_off_the_packages_jobs_on_the_listing(): void
    {
        // Private-sale listings are opened by the agency's team in the agency's Listing Studio.
        $principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $listing = $this->listing('assisted', ['photos', 'negotiate']);
        $this->actingAs($principal)->get("/agency/listings/{$listing->public_id}/edit")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('packageJobs.package', 'Helping Hand')->where('packageJobs.level', 'Agent-assisted')
                ->where('packageJobs.jobs.0', ['key' => 'photos', 'label' => 'Professional photos', 'done' => false]));

        $this->put("/agency/listings/{$listing->public_id}/package-jobs", ['job' => 'photos', 'done' => true])->assertRedirect();
        $this->assertSame(['photos'], $listing->fresh()?->package_jobs_done);
        $this->put("/agency/listings/{$listing->public_id}/package-jobs", ['job' => 'settlement', 'done' => true])->assertStatus(422); // not in the package
        $this->put("/agency/listings/{$listing->public_id}/package-jobs", ['job' => 'photos', 'done' => false]);
        $this->assertSame([], $listing->fresh()?->package_jobs_done);

        $this->actingAs($this->seller)->get("/seller/listings/{$listing->public_id}/edit")->assertInertia(fn (AssertableInertia $page) => $page->where('packageJobs', null));
    }
}
