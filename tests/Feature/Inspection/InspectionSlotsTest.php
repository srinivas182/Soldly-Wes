<?php

namespace Tests\Feature\Inspection;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Inspection\Notifications\SellerChangedTimes;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 47.1: private times as bookable slots, group open homes, and sellers managing times. */
class InspectionSlotsTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09 09:00', 'Australia/Sydney'));
        config(['inertia.ssr.enabled' => false, 'inbox.inbound_domain' => 'in.soldly.test', 'soldly.domains.house' => 'homes.soldly.test']);
        Notification::fake();
        Http::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Kate Seller']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(3),
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{name: string, email: string} */
    private function buyer(string $name): array
    {
        return ['name' => $name, 'email' => Str::slug($name).'@example.com'];
    }

    public function test_a_private_window_becomes_slots_that_lock_when_booked(): void
    {
        $this->actingAs($this->seller)->post('/seller/inspections', ['listing' => $this->listing->public_id, 'kind' => 'private_slots', 'date' => '2026-12-12',
            'start' => '09:00', 'end' => '10:30', 'minutes' => 30, 'gap' => 0])->assertSessionHasNoErrors()->assertSessionHas('status', '3 private times added. Buyers can book one each on the listing page.');
        $slots = Inspection::query()->where('bookable', true)->orderBy('starts_at')->get();
        $this->assertCount(3, $slots);
        $this->assertSame([InspectionType::Private, 1], [$slots[0]->type, $slots[0]->capacity]);
        $this->assertCount(1, $slots->pluck('window_key')->unique());

        // The first buyer (with a friend) takes the 9:00 time; the next buyer is told it's gone.
        $inspections = app(Inspections::class);
        $inspections->book($slots[0], [...$this->buyer('Ann Buyer'), 'people' => 2]);
        $this->assertSame(0, $slots[0]->placesLeft());
        try {
            $inspections->book($slots[0]->fresh() ?? $slots[0], $this->buyer('Ben Buyer'));
            $this->fail('A taken slot was booked twice.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('just been taken', $e->getMessage());
        }
        $this->assertSame(1, InspectionBooking::query()->where('inspection_id', $slots[0]->id)->count());

        // The listing page offers only the free times; cancelling frees the slot again.
        $public = collect(app(PublicListings::class)->page($this->listing->fresh() ?? $this->listing)['inspections'])->where('private', true);
        $this->assertSame([$slots[1]->id, $slots[2]->id], $public->pluck('id')->values()->all());
        $inspections->cancelBooking(InspectionBooking::query()->sole());
        $this->assertSame(1, $slots[0]->placesLeft());

        // A gap between buyers, and clashes with existing times are left out.
        $this->post('/seller/inspections', ['listing' => $this->listing->public_id, 'kind' => 'private_slots', 'date' => '2026-12-12', 'start' => '10:00', 'end' => '11:30', 'minutes' => 20, 'gap' => 10])
            ->assertSessionHas('status', '2 private times added. Buyers can book one each on the listing page.'); // 10:00 clashes, 10:30 and 11:00 fit
        $this->post('/seller/inspections', ['listing' => $this->listing->public_id, 'kind' => 'private_slots', 'date' => '2026-12-12', 'start' => '09:00', 'end' => '10:00', 'minutes' => 30])
            ->assertSessionHasErrors('starts_at');
        $this->post('/seller/inspections', ['listing' => $this->listing->public_id, 'kind' => 'private_slots', 'date' => '2026-12-13', 'start' => '09:00', 'end' => '10:00', 'minutes' => 25])
            ->assertSessionHasErrors('minutes');

        // Withdraw a window: free times go, booked ones stay.
        $inspections->book($slots[1], $this->buyer('Cat Buyer'));
        $this->post('/seller/inspections/windows/'.$slots[0]->window_key.'/withdraw')->assertSessionHas('status', '2 free times removed. Booked times stay.');
        $this->assertNull($slots[1]->fresh()?->cancelled_at);
        $this->assertNotNull($slots[2]->fresh()?->cancelled_at);
        $other = User::factory()->create();
        Listing::factory()->create(['agency_id' => null, 'seller_id' => $other->id, 'status' => ListingStatus::Active]);
        $this->actingAs($other)->post('/seller/inspections/windows/'.$slots[0]->window_key.'/withdraw')->assertNotFound(); // another seller's window
    }

    public function test_open_homes_stay_unlimited_unless_capped(): void
    {
        $this->actingAs($this->seller)->post('/seller/inspections', ['listing' => $this->listing->public_id, 'date' => '2026-12-12', 'start' => '11:00', 'end' => '11:30'])->assertSessionHasNoErrors();
        $open = Inspection::query()->sole();
        $this->assertFalse($open->bookable);
        $this->assertNull($open->placesLeft());
        foreach (range(1, 8) as $n) {
            app(Inspections::class)->book($open, [...$this->buyer("Buyer {$n}"), 'people' => 3]);
        }
        $this->assertSame(8, InspectionBooking::query()->count());
        $open->forceFill(['capacity' => 25])->save();
        $this->assertSame(1, $open->placesLeft()); // people still count at open homes
    }

    public function test_the_seller_of_an_agency_listing_manages_times_when_allowed_and_the_agent_is_told(): void
    {
        $agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $sam = User::factory()->memberOf($agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'seller_id' => null, 'lead_agent_id' => $sam->id, 'status' => ListingStatus::Active, 'state' => 'NSW']);
        $settings = ListingOfferSettings::for($listing->id);
        $settings->vendor_token = Str::random(40);
        $settings->save();
        $page = '/vendor/'.$settings->vendor_token;

        // On by default: the seller adds an open home and private times from their page.
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('times.can_manage', true)->has('times.upcoming', 0));
        $this->post($page.'/inspections', ['kind' => 'open_home', 'date' => '2026-12-12', 'start' => '11:00', 'end' => '11:30'])->assertSessionHasNoErrors();
        $this->post($page.'/inspections', ['kind' => 'private_slots', 'date' => '2026-12-12', 'start' => '13:00', 'end' => '14:00', 'minutes' => 30, 'gap' => 0])->assertSessionHasNoErrors();
        $this->assertSame(3, Inspection::query()->where('listing_id', $listing->id)->where('added_by_seller', true)->where('host_user_id', $sam->id)->count());
        Notification::assertSentTo($sam, SellerChangedTimes::class, 2);
        $open = Inspection::query()->where('listing_id', $listing->id)->where('type', InspectionType::OpenHome->value)->sole();
        $this->post($page.'/inspections/'.$open->id.'/cancel')->assertSessionHasNoErrors();
        $this->assertNotNull($open->fresh()?->cancelled_at);
        Notification::assertSentTo($sam, SellerChangedTimes::class, 3);

        // The agent turns it off for this listing: the seller sees the times but can't change them.
        $this->actingAs($sam)->put("/agent/inspections/listings/{$listing->public_id}/seller-times", ['seller_manages' => false])->assertSessionHasNoErrors();
        $this->get('/agent/inspections')->assertInertia(fn (AssertableInertia $p) => $p->where('listings.0.seller_manages', false)->where('sellerDefault', null));
        auth()->logout();
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('times.can_manage', false)->has('times.upcoming', 2));
        $this->post($page.'/inspections', ['kind' => 'open_home', 'date' => '2026-12-13', 'start' => '11:00', 'end' => '11:30'])->assertForbidden();

        // The agency default covers listings nobody has set; only principals and admins change it.
        $this->actingAs($sam)->put('/agency/inspections/seller-times-default', ['seller_manages' => false])->assertForbidden();
        $this->actingAs($principal)->put('/agency/inspections/seller-times-default', ['seller_manages' => false])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $agency->fresh()?->seller_manages_inspections);
        $other = Listing::factory()->create(['agency_id' => $agency->id, 'seller_id' => null, 'lead_agent_id' => $sam->id, 'status' => ListingStatus::Active, 'state' => 'NSW']);
        $this->get('/agency/inspections')->assertInertia(fn (AssertableInertia $p) => $p->where('sellerDefault', false)
            ->where('listings', fn ($ls) => collect($ls)->firstWhere('id', $other->public_id)['seller_manages'] === false));
    }
}
