<?php

namespace Tests\Feature\Listing;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Exceptions\InvalidListingStatusChange;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLog;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_listing_gets_a_public_ulid_used_in_urls(): void
    {
        $listing = Listing::factory()->create();

        $this->assertMatchesRegularExpression('/^[0-9a-hjkmnp-tv-z]{26}$/i', $listing->public_id);
        $this->assertSame('public_id', $listing->getRouteKeyName());
        $this->assertSame(ListingStatus::Draft, $listing->refresh()->status);
    }

    public function test_status_moves_follow_the_rules_and_stamp_dates(): void
    {
        $listing = Listing::factory()->create();

        $listing->moveTo(ListingStatus::Active);
        $this->assertNotNull($listing->listed_at);

        $listing->moveTo(ListingStatus::UnderOffer);
        $this->assertNotNull($listing->under_offer_at);

        $listing->moveTo(ListingStatus::Sold);
        $this->assertNotNull($listing->sold_at);
        $this->assertSame(ListingStatus::Sold, $listing->refresh()->status);
    }

    public function test_impossible_status_moves_are_refused(): void
    {
        $listing = Listing::factory()->create();

        $this->expectException(InvalidListingStatusChange::class);
        $this->expectExceptionMessage('A listing that is "Draft" cannot be changed to "Sold".');

        $listing->moveTo(ListingStatus::Sold);
    }

    public function test_sold_listings_can_only_be_archived(): void
    {
        $this->assertSame([ListingStatus::Archived], ListingStatus::Sold->allowedNext());
        $this->assertSame([], ListingStatus::Archived->allowedNext());
        $this->assertTrue(ListingStatus::UnderOffer->canMoveTo(ListingStatus::Active));
    }

    public function test_lowest_price_cannot_exceed_highest_price(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Listing::factory()->create(['price_min' => 900000, 'price_max' => 800000]);
    }

    public function test_unknown_property_types_are_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Listing::factory()->create(['property_type' => 'castle']);
    }

    public function test_display_address_can_hide_the_street(): void
    {
        $listing = Listing::factory()->make([
            'unit_number' => '3', 'street_number' => '22', 'street_name' => 'Bay Road',
            'suburb_name' => 'Northbank', 'state' => 'QLD', 'postcode' => '4560',
        ]);

        $this->assertSame('3/22 Bay Road, Northbank QLD 4560', $listing->displayAddress());

        $listing->display_street_address = false;
        $this->assertSame('Northbank QLD 4560', $listing->displayAddress());
    }

    public function test_published_and_price_scopes(): void
    {
        Listing::factory()->active()->create(['price_min' => 800000, 'price_max' => 850000]);
        Listing::factory()->active()->create(['price_min' => 1200000, 'price_max' => 1300000]);
        Listing::factory()->create(['price_min' => 800000, 'price_max' => 850000]);

        $this->assertSame(2, Listing::query()->published()->count());
        $this->assertSame(1, Listing::query()->published()->priceBetween(700000, 900000)->count());
        $this->assertSame(1, Listing::query()->published()->priceBetween(1250000, null)->count());
    }

    public function test_near_finds_listings_within_a_radius(): void
    {
        Listing::factory()->active()->create(['latitude' => '-26.6500', 'longitude' => '153.1000']);
        Listing::factory()->active()->create(['latitude' => '-27.4700', 'longitude' => '153.0250']);

        $this->assertSame(1, Listing::query()->near(-26.65, 153.10, 10)->count());
        $this->assertSame(2, Listing::query()->near(-26.65, 153.10, 150)->count());
    }

    public function test_agency_listings_are_scoped_but_private_seller_listings_are_reachable_by_seller(): void
    {
        [$north, $south] = Agency::factory()->count(2)->create();
        $seller = User::factory()->create();
        Listing::factory()->create(['agency_id' => $north->id, 'seller_id' => $seller->id]);
        Listing::factory()->create(['agency_id' => $south->id]);

        $current = app(CurrentAgency::class);
        $this->assertSame(1, $current->actingAs($north, fn () => Listing::query()->count()));
        $this->assertSame(1, $current->actingAs($south, fn () => Listing::query()->count()));
        $this->assertSame(1, Listing::query()->where('seller_id', $seller->id)->count());
        $this->assertTrue(Listing::query()->where('seller_id', $seller->id)->firstOrFail()->isPrivateSale());
    }

    public function test_listing_changes_are_audited(): void
    {
        $listing = Listing::factory()->create(['headline' => 'Old']);
        $listing->update(['headline' => 'New']);

        $log = AuditLog::query()->where('event', 'listing.updated')->latest('id')->firstOrFail();
        $this->assertSame(['headline' => 'Old'], $log->old_values);
        $this->assertSame(['headline' => 'New'], $log->new_values);
    }

    public function test_media_returns_a_public_url_in_order(): void
    {
        $listing = Listing::factory()->create();
        $listing->media()->create(['type' => MediaType::Photo, 'url' => 'https://cdn.example.com/2.jpg', 'position' => 2]);
        $listing->media()->create(['type' => MediaType::Photo, 'url' => 'https://cdn.example.com/1.jpg', 'position' => 1, 'is_hero' => true]);
        $listing->media()->create(['type' => MediaType::FloorPlan, 'url' => 'https://cdn.example.com/plan.png', 'position' => 0]);

        $this->assertSame(['https://cdn.example.com/1.jpg', 'https://cdn.example.com/2.jpg'], $listing->photos->map->publicUrl()->all());
        $this->assertCount(3, $listing->media);
    }

    public function test_inspections_must_end_after_they_start(): void
    {
        $listing = Listing::factory()->create();

        $this->expectException(\InvalidArgumentException::class);

        $listing->inspections()->create(['starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->subMinutes(5)]);
    }

    public function test_upcoming_inspections_skip_cancelled_and_past_ones(): void
    {
        $listing = Listing::factory()->create();
        $listing->inspections()->create(['starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30)]);
        $listing->inspections()->create(['starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addMinutes(30), 'cancelled_at' => now()]);
        $listing->inspections()->create(['starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addMinutes(30)]);

        $this->assertSame(1, Inspection::query()->upcoming()->count());
    }

    public function test_categories_map_to_reaxml_elements(): void
    {
        $this->assertSame('residential', PropertyCategory::Residential->reaxmlElement(ListingType::Sale));
        $this->assertSame('rental', PropertyCategory::Residential->reaxmlElement(ListingType::Rental));
        $this->assertSame('holidayRental', PropertyCategory::HolidayRental->reaxmlElement(ListingType::Rental));
        $this->assertSame('current', ListingStatus::UnderOffer->reaxmlStatus());
        $this->assertSame('offmarket', ListingStatus::OffMarket->reaxmlStatus());
    }
}
