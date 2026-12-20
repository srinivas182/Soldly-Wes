<?php

namespace Tests\Feature\Listing;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingApprovals;
use App\Domain\Listing\Review\Notifications\ListingSubmitted;
use App\Domain\Listing\Studio\PriceRules;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 48.25: agents and principals start a sale listing in the back office (Wes demo guide, 20 Dec 2026). */
class NewSaleListingTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    /** @return array<string, mixed> */
    private function home(array $extra = []): array
    {
        return ['street_address' => '14 Pakington Street', 'suburb' => 'Geelong West', 'state' => 'VIC', 'postcode' => '3218', 'property_type' => 'house',
            'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1, 'sale_method' => 'private_treaty', 'price_min' => 850000, 'price_max' => 920000] + $extra;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency = Agency::factory()->create(['licence_state' => 'VIC']);
    }

    public function test_an_agent_starts_their_own_sale_listing_and_goes_to_the_studio(): void
    {
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get('/agent/listings/new')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('listing/new-listing')->where('area', 'agent')->where('defaultState', 'VIC')->where('agents', [])->where('methods.auction', 'Auction'));

        $response = $this->actingAs($agent)->post('/agent/listings/new', $this->home(['lead_agent_id' => 999]));
        $listing = Listing::query()->withoutGlobalScopes()->sole();
        $response->assertRedirect("/agent/listings/{$listing->public_id}/edit");
        $this->assertSame(ListingType::Sale, $listing->listing_type);
        $this->assertSame('draft', $listing->status->value ?? $listing->status);
        $this->assertSame($agent->id, $listing->lead_agent_id); // an agent can't hand it to someone else
        $this->assertSame($this->agency->id, $listing->agency_id);
        $this->assertSame(['14', 'Pakington Street', 'Geelong West', 850000, 920000], [$listing->street_number, $listing->street_name, $listing->suburb_name, $listing->price_min, $listing->price_max]);
    }

    public function test_the_price_entered_is_how_buyers_see_it_straight_away(): void
    {
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $cases = [
            [['price_min' => 850000, 'price_max' => 920000], 'range', 920000, '$850,000 – $920,000'],
            [['price_min' => 850000, 'price_max' => null], 'exact', null, '$850,000'],
            [['sale_method' => 'offers_over', 'price_min' => 990000, 'price_max' => null], 'offers_over', null, 'Offers over $990,000'],
        ];
        foreach ($cases as [$input, $mode, $max, $display]) {
            $this->actingAs($agent)->post('/agent/listings/new', array_merge($this->home(), $input))->assertSessionHasNoErrors();
            $listing = Listing::query()->withoutGlobalScopes()->latest('id')->first();
            $this->assertSame([$mode, $max, $display], [$listing->price_mode, $listing->price_max, $listing->price_display]);
        }

        $this->actingAs($agent)->post('/agent/listings/new', array_merge($this->home(), ['price_min' => null, 'price_max' => null]))->assertSessionHasNoErrors();
        $listing = Listing::query()->withoutGlobalScopes()->latest('id')->first();
        $listing->price_mode = 'hidden';
        $this->assertSame('Contact agent', PriceRules::display($listing)); // an agency's own listing, not a private seller's
    }

    public function test_the_principal_chooses_the_lead_agent_from_the_team(): void
    {
        $principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Grace Taylor']);
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Ryan Cooper']);
        User::factory()->memberOf($this->agency, AgencyRole::Assistant)->create(['name' => 'Tom Lee']);
        $outsider = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Agent)->create();

        $this->actingAs($principal)->get('/agency/listings/new')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('agents', [['id' => $principal->id, 'name' => 'Grace Taylor'], ['id' => $agent->id, 'name' => 'Ryan Cooper']]));

        $this->actingAs($principal)->post('/agency/listings/new', $this->home(['lead_agent_id' => $outsider->id]))->assertSessionHasErrors(['lead_agent_id' => 'Choose someone on your team.']);
        $this->actingAs($principal)->post('/agency/listings/new', $this->home(['lead_agent_id' => $agent->id]))->assertSessionHasNoErrors();
        $this->assertSame($agent->id, Listing::query()->withoutGlobalScopes()->sole()->lead_agent_id);
    }

    public function test_bad_input_and_assistants_are_refused(): void
    {
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->post('/agent/listings/new', ['street_address' => '', 'state' => 'XX', 'postcode' => '32', 'sale_method' => 'raffle', 'price_min' => 900000, 'price_max' => 800000])
            ->assertSessionHasErrors(['street_address', 'suburb', 'state', 'postcode' => 'Enter the 4-digit postcode.', 'sale_method', 'price_max' => 'The top of the price guide must be at least the bottom.']);
        $this->assertSame(0, Listing::query()->withoutGlobalScopes()->count());

        $assistant = User::factory()->memberOf($this->agency, AgencyRole::Assistant)->create();
        $this->actingAs($assistant)->post('/agency/listings/new', $this->home())->assertForbidden();
        // QA round 4: the button is greyed out for them, with the reason, instead of leading to a 403 page.
        $this->actingAs($assistant)->get('/agency/listings')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canStartListing', false));
        $this->actingAs($agent)->get('/agent/listings')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canStartListing', true));
        $this->actingAs(User::factory()->create())->get('/agent/listings/new')->assertForbidden();
    }

    public function test_a_back_office_listing_is_sent_for_approval_without_a_seller_package(): void
    {
        Notification::fake();
        $principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->post('/agent/listings/new', $this->home())->assertSessionHasNoErrors();
        $listing = Listing::query()->withoutGlobalScopes()->sole();

        // Not ready yet: the studio says what is missing.
        $this->actingAs($agent)->post("/agent/listings/{$listing->public_id}/submit")->assertSessionHasErrors('listing');
        $this->assertSame(ListingStatus::Draft, $listing->fresh()->status);
        $this->actingAs($agent)->get("/agent/listings/{$listing->public_id}/edit")->assertInertia(fn (AssertableInertia $page) => $page->where('listing.agency_led', true));

        // The agency's own listing needs no seller package; the principal is asked to approve it.
        $review = app(ListingApprovals::class)->submit($listing->fresh(), $agent);
        $this->assertSame(ListingStatus::PendingApproval, $listing->fresh()->status);
        $this->assertSame($this->agency->id, $review->agency_id);
        Notification::assertSentTo($principal, ListingSubmitted::class);

        // A private seller's listing still needs a package.
        $sellers = Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => User::factory()->create()->id, 'seller_package_id' => null, 'status' => 'draft']);
        $this->expectException(ValidationException::class);
        app(ListingApprovals::class)->submit($sellers, null);
    }
}
