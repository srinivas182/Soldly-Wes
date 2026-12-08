<?php

namespace Tests\Feature\Listing;

use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Score\ListingScore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ListingScoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create([
            'agency_id' => null, 'listing_type' => ListingType::Sale, 'category' => PropertyCategory::Residential, 'property_type' => 'house',
            'street_name' => 'Harbour St', 'headline' => null, 'description' => null, 'bedrooms' => null, 'bathrooms' => null,
            'price_min' => null, 'price_max' => null, 'price_display' => null, 'features' => [], ...$attributes,
        ]);
    }

    /**
     * @param  list<array{key: string, message: string}>  $checks
     */
    private function photo(Listing $listing, int $position, array $checks = []): void
    {
        ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => "p{$position}.jpg", 'position' => $position, 'is_hero' => $position === 1, 'checks' => $checks]);
    }

    private function parts(Listing $listing): array
    {
        return collect(app(ListingScore::class)->for($listing)['parts'])->pluck('points', 'key')->all();
    }

    public function test_an_empty_draft_scores_low_and_points_at_the_biggest_fix(): void
    {
        $result = app(ListingScore::class)->for($this->listing());

        $this->assertSame(['details' => 6, 'photos' => 0, 'words' => 0, 'price' => 0, 'floor_plan' => 0, 'features' => 0], collect($result['parts'])->pluck('points', 'key')->all());
        $this->assertSame(6, $result['score']);
        $this->assertSame(['tip' => 'Add photos: listings with photos get far more enquiries', 'gain' => 25], $result['next']); // the biggest gain first
    }

    public function test_a_complete_listing_scores_100(): void
    {
        $listing = $this->listing([
            'headline' => 'Light-filled family home near the beach',
            'description' => str_repeat('Three bedrooms, two bathrooms and a sunny deck with garden views. ', 15),
            'bedrooms' => 3, 'bathrooms' => 2, 'price_min' => 1200000, 'price_display' => '$1,200,000',
            'features' => ['dishwasher', 'deck', 'solar_panels'],
        ]);
        foreach (range(1, 10) as $i) {
            $this->photo($listing, $i);
        }
        ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::FloorPlan, 'path' => 'plan.pdf', 'position' => 1]);

        $result = app(ListingScore::class)->for($listing);
        $this->assertSame(100, $result['score']);
        $this->assertNull($result['next']);
    }

    public function test_photo_points_count_number_cover_and_quality(): void
    {
        $listing = $this->listing();
        foreach (range(1, 5) as $i) {
            $this->photo($listing, $i, $i <= 2 ? [['key' => 'dark', 'message' => 'Very dark.']] : []);
        }

        // 5 of 10 photos (6 of 12), a cover (3), 3 of 5 without warnings (3 of 5), and with no rooms
        // labelled yet, 5 photos stand in for variety (5 of 5).
        $this->assertSame(17, $this->parts($listing)['photos']);
    }

    public function test_wording_issues_and_short_text_cost_points(): void
    {
        $listing = $this->listing(['headline' => 'Perfect for couples', 'description' => str_repeat('word ', 75)]);

        // Headline 4, half the length (4 of 8), no points for wording with an issue.
        $this->assertSame(8, $this->parts($listing)['words']);
    }

    public function test_land_and_businesses_are_not_marked_down_for_a_floor_plan_or_features(): void
    {
        $land = $this->listing(['category' => PropertyCategory::Land, 'property_type' => 'residential_land', 'land_area' => null]);
        $parts = $this->parts($land);
        $this->assertSame(10, $parts['floor_plan']);
        $this->assertSame(5, $parts['features']);
        $this->assertSame('Add the headline', collect(app(ListingScore::class)->for($land)['parts'])->firstWhere('key', 'details')['tip']); // no bedrooms asked for on land

        $rental = $this->listing(['listing_type' => ListingType::Rental, 'rent_per_week' => 750]);
        $this->assertSame(10, $this->parts($rental)['price']);
    }

    public function test_the_score_is_shown_and_kept_up_to_date(): void
    {
        $seller = User::factory()->create();
        $listing = $this->listing(['seller_id' => $seller->id]);

        $this->actingAs($seller)->patchJson("/seller/listings/{$listing->public_id}", ['headline' => 'Sunny home', 'bedrooms' => 3, 'bathrooms' => 2])
            ->assertOk()
            ->assertJsonPath('listing.score.score', 28); // details 24 of 30 (description missing) + headline 4
        $this->assertSame(28, $listing->refresh()->listing_score);

        $this->actingAs($seller)->get('/seller')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listings.0.score', 28)
            ->where('listings.0.nextFix.tip', 'Add photos: listings with photos get far more enquiries'));
    }
}
