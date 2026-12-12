<?php

namespace Tests\Feature\Seller;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** A private seller can change their live listing, within limits (Sprint 26.4, S-02). */
class SellerLiveEditTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Olivia Grant']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(3),
            'state' => 'QLD', 'street_number' => '14', 'street_name' => 'Gull Street', 'headline' => 'Room to grow in Seaview',
            'description' => str_repeat('A bright family home close to the beach and the shops. ', 3)]);
    }

    private function url(): string
    {
        return '/seller/listings/'.$this->listing->public_id;
    }

    public function test_the_studio_opens_for_a_live_listing_with_the_address_fixed(): void
    {
        $this->actingAs($this->seller)->get($this->url().'/edit')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canEdit', true)
            ->where('lockReason', null)
            ->where('fixedFields', fn ($fields) => collect($fields)->contains('street_name') && collect($fields)->contains('property_type')));
    }

    public function test_a_seller_changes_text_on_a_live_listing(): void
    {
        $this->actingAs($this->seller)->patchJson($this->url(), ['headline' => 'Room to grow, close to the beach'])->assertOk();
        $this->assertSame('Room to grow, close to the beach', $this->listing->refresh()->headline);
        $this->assertSame(ListingStatus::Active, $this->listing->status); // still live
    }

    public function test_the_address_stays_as_approved(): void
    {
        $this->actingAs($this->seller)->patchJson($this->url(), ['street_name' => 'Pelican Street'])
            ->assertStatus(422)->assertJsonValidationErrors('street_name');
        $this->assertSame('Gull Street', $this->listing->refresh()->street_name);

        // Sending the same value back (as a full form would) is fine.
        $this->actingAs($this->seller)->patchJson($this->url(), ['street_name' => 'Gull Street', 'headline' => 'Room to grow'])->assertOk();
    }

    public function test_contact_details_in_the_text_are_refused_and_nothing_is_saved(): void
    {
        $before = $this->listing->description;

        $this->actingAs($this->seller)->patchJson($this->url(), ['description' => $before.' Call Olivia on 0412 555 019 to see it.'])
            ->assertStatus(422)
            ->assertJsonPath('errors.description.0', fn (string $m) => str_contains($m, 'Take out the contact details (phone number)'));
        $this->assertSame($before, $this->listing->refresh()->description);
    }

    public function test_sold_listings_stay_locked_and_withdrawn_ones_can_be_finished_and_resubmitted(): void
    {
        $this->listing->forceFill(['status' => ListingStatus::Sold])->save();
        $this->actingAs($this->seller)->get($this->url().'/edit')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canEdit', false)->where('lockReason', 'Your home has sold, so the listing can no longer be changed.'));
        $this->actingAs($this->seller)->patchJson($this->url(), ['headline' => 'No'])->assertForbidden();

        $this->listing->forceFill(['status' => ListingStatus::Withdrawn])->save();
        $this->actingAs($this->seller)->patchJson($this->url(), ['street_name' => 'Gull St'])->assertOk(); // not live: all of it can change
    }
}
