<?php

namespace Tests\Feature\Listing;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingChecks;
use App\Domain\Listing\Studio\ListingSchema;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ListingStudioTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->seller = User::factory()->create();
        $this->listing = Listing::factory()->create([
            'agency_id' => null, 'seller_id' => $this->seller->id, 'listing_type' => ListingType::Sale,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'state' => 'NSW',
            'price_min' => null, 'price_max' => null, 'price_display' => null, 'headline' => null, 'description' => null,
        ]);
    }

    private function save(array $data, ?User $as = null, string $area = 'seller')
    {
        return $this->actingAs($as ?? $this->seller)->patchJson("/{$area}/listings/{$this->listing->public_id}", $data);
    }

    /**
     * @return list<string>
     */
    private function sectionKeys(Listing $listing): array
    {
        return array_column(app(ListingSchema::class)->sections($listing), 'key');
    }

    public function test_the_form_adapts_to_the_category(): void
    {
        $this->assertSame(['property', 'features', 'price', 'words'], $this->sectionKeys($this->listing));

        $land = Listing::factory()->make(['category' => PropertyCategory::Land, 'property_type' => 'residential_land', 'listing_type' => ListingType::Sale]);
        $this->assertSame(['property', 'price', 'words'], $this->sectionKeys($land));
        $landFields = array_column(app(ListingSchema::class)->sections($land)[0]['fields'], 'key');
        $this->assertNotContains('bedrooms', $landFields);
        $this->assertContains('zoning', $landFields);

        $shop = Listing::factory()->make(['category' => PropertyCategory::Commercial, 'property_type' => 'retail', 'listing_type' => ListingType::Sale]);
        $this->assertSame(['property', 'lease', 'features', 'price', 'words'], $this->sectionKeys($shop));

        $business = Listing::factory()->make(['category' => PropertyCategory::Business, 'property_type' => 'business', 'listing_type' => ListingType::Sale]);
        $this->assertSame(['property', 'business', 'price', 'words'], $this->sectionKeys($business));

        $rental = Listing::factory()->make(['category' => PropertyCategory::Residential, 'property_type' => 'unit', 'listing_type' => ListingType::Rental]);
        $price = collect(app(ListingSchema::class)->sections($rental))->firstWhere('key', 'price');
        $this->assertSame(['rent_per_week', 'bond', 'available_from'], array_column($price['fields'], 'key'));
    }

    public function test_the_seller_opens_the_studio_and_autosaves_changes(): void
    {
        $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/edit")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('listing/studio')
                ->where('area', 'seller')
                ->where('canEdit', true)
                ->where('listing.values.property_type', 'house'));

        $this->save(['bedrooms' => 3, 'bathrooms' => '2', 'features' => ['dishwasher', 'solar_panels'], 'headline' => 'Sunny family home', 'ignored_field' => 'x'])
            ->assertOk()
            ->assertJsonPath('listing.values.bedrooms', 3)
            ->assertJsonPath('form_changed', false);

        $this->listing->refresh();
        $this->assertSame(2, $this->listing->bathrooms);
        $this->assertSame(['dishwasher', 'solar_panels'], $this->listing->features);
        $this->assertSame('Sunny family home', $this->listing->headline);
        $this->assertTrue(OutboxEvent::query()->where('aggregate_id', $this->listing->id)->where('event_type', 'listing.updated')->exists());

        $this->save(['features' => []])->assertOk();
        $this->assertSame([], $this->listing->refresh()->features);

        $this->save(['bedrooms' => 150, 'features' => ['jacuzzi'], 'headline' => str_repeat('x', 81)])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['bedrooms', 'features.0', 'headline']);
    }

    public function test_features_match_socialrealestate_ai_and_accessibility_is_explained_sprint_71_1(): void
    {
        $features = collect(app(ListingSchema::class)->sections($this->listing))->firstWhere('key', 'features');
        $field = $features['fields'][0];
        $this->assertSame(['general', 'indoor', 'outdoor', 'heating_cooling', 'accessibility', 'nearby', 'services'], array_keys($field['groups']));
        $this->assertSame('Heating and cooling', $field['group_labels']['heating_cooling']);
        $this->assertCount(11, $field['groups']['accessibility']);
        $this->assertStringContainsString('no step or lip', $field['meanings']['roll_in_shower']);
        $this->assertSame('accessibility_details', $features['fields'][1]['key']);

        // Every code from before still means something, so no listing loses a feature.
        $all = array_merge(...array_values($field['groups']));
        foreach (['air_conditioning', 'built_in_wardrobes', 'outdoor_entertaining', 'garden', 'water_tank', 'heat_pump', 'wide_doorways', 'accessible_bathroom', 'lift'] as $old) {
            $this->assertArrayHasKey($old, $all, $old);
        }

        $this->save(['features' => ['roll_in_shower', 'cafes', 'nbn'], 'accessibility_details' => 'Doorways 900 mm'])->assertOk();
        $this->listing->refresh();
        $this->assertSame(['roll_in_shower', 'cafes', 'nbn'], $this->listing->features);
        $this->assertSame('Doorways 900 mm', $this->listing->accessibility_details);
        $this->save(['accessibility_details' => str_repeat('x', 1001)])->assertStatus(422)->assertJsonValidationErrors(['accessibility_details']);
    }

    public function test_changing_the_property_type_changes_the_category_and_the_form(): void
    {
        $this->save(['property_type' => 'rural_land'])->assertOk()->assertJsonPath('form_changed', true)->assertJsonPath('listing.category', 'rural');
        $this->assertSame(PropertyCategory::Rural, $this->listing->refresh()->category);

        $this->save(['property_type' => 'castle'])->assertStatus(422);
    }

    public function test_price_modes_write_what_buyers_see(): void
    {
        $this->save(['sale_method' => 'private_treaty', 'price_mode' => 'range', 'price_min' => '$850,000', 'price_max' => 900000])->assertStatus(422); // money arrives clean from the form

        $this->save(['sale_method' => 'private_treaty', 'price_mode' => 'range', 'price_min' => 850000, 'price_max' => 900000])
            ->assertOk()->assertJsonPath('listing.price_display', '$850,000 – $900,000');

        $this->save(['price_max' => 800000])->assertStatus(422)->assertJsonValidationErrors('price_max');

        $this->save(['price_mode' => 'offers_over'])->assertOk()->assertJsonPath('listing.price_display', 'Offers over $850,000');
        $this->assertNull($this->listing->refresh()->price_max);

        $this->save(['price_mode' => 'exact', 'price_min' => 875000])->assertOk();
        $this->assertSame(875000, $this->listing->refresh()->price_max);
        $this->assertSame('$875,000', $this->listing->price_display);

        $this->save(['sale_method' => 'auction', 'price_mode' => 'hidden'])->assertOk()->assertJsonPath('listing.price_display', 'Auction');
        $this->assertFalse($this->listing->refresh()->show_price);
        $this->assertSame(875000, $this->listing->price_min); // still used for search
        $this->assertSame(SaleMethod::Auction, $this->listing->sale_method);
    }

    public function test_state_price_rules_are_explained(): void
    {
        $this->listing->forceFill(['state' => 'VIC'])->save();
        $this->save(['sale_method' => 'private_treaty', 'price_mode' => 'range', 'price_min' => 800000, 'price_max' => 950000])
            ->assertJsonPath('listing.warnings.0', 'In Victoria an advertised price range can be no more than 10% wide. Narrow the range or show one price.');

        $this->listing->forceFill(['state' => 'QLD'])->save();
        $this->save(['sale_method' => 'auction', 'price_mode' => 'exact', 'price_min' => 800000])
            ->assertJsonPath('listing.warnings.0', 'In Queensland, agents cannot publish a price guide for an auction. Choose "Hide the price".');
    }

    public function test_commercial_and_business_details_are_kept_together(): void
    {
        $this->save(['property_type' => 'retail']);
        $this->save(['lease_details' => ['tenanted' => true, 'annual_rent' => 52000]])->assertOk();
        $this->save(['lease_details' => ['lease_end' => '2029-06-30']])->assertOk();
        $this->assertSame(['tenanted' => true, 'annual_rent' => 52000, 'lease_end' => '2029-06-30'], $this->listing->refresh()->lease_details);

        $this->save(['property_type' => 'business']);
        $this->save(['business_details' => ['business_type' => 'Café', 'turnover' => '250k_1m']])->assertOk();
        $this->assertSame('Café', $this->listing->refresh()->business_details['business_type'] ?? null);
    }

    public function test_sellers_edit_only_their_own_drafts(): void
    {
        $other = User::factory()->create();
        Listing::factory()->create(['agency_id' => null, 'seller_id' => $other->id]);
        $this->save(['bedrooms' => 2], $other)->assertNotFound();

        $this->listing->moveTo(ListingStatus::PendingApproval);
        $this->save(['bedrooms' => 2])->assertForbidden();
        $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/edit")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', false)->where('lockReason', fn ($r) => str_contains((string) $r, 'waiting for approval')));
    }

    public function test_agencies_and_the_soldly_team_edit_listings_on_their_storefronts(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $agencyListing = Listing::factory()->create(['agency_id' => $agency->id, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Draft]);
        $agencyListing->moveTo(ListingStatus::PendingApproval);

        $this->actingAs($principal)->patchJson("/agency/listings/{$agencyListing->public_id}", ['headline' => 'Approver tidy-up'])->assertOk();
        $this->assertSame('Approver tidy-up', $agencyListing->refresh()->headline);
        $this->actingAs($agent)->patchJson("/agency/listings/{$agencyListing->public_id}", ['headline' => 'No'])->assertForbidden();
        $this->actingAs($principal)->patchJson("/agency/listings/{$this->listing->public_id}", ['headline' => 'Not ours'])->assertNotFound();

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get("/admin/listings/{$this->listing->public_id}/edit")->assertInertia(fn (AssertableInertia $page) => $page->where('area', 'admin')->where('canEdit', true));
        $this->actingAs($admin)->patchJson("/admin/listings/{$this->listing->public_id}", ['bedrooms' => 4])->assertOk();
        $this->actingAs($admin)->patchJson("/admin/listings/{$agencyListing->public_id}", ['bedrooms' => 4])->assertNotFound();
    }

    public function test_required_details_follow_the_category(): void
    {
        $land = Listing::factory()->create(['agency_id' => null, 'category' => PropertyCategory::Land, 'property_type' => 'residential_land', 'bedrooms' => null, 'land_area' => null,
            'headline' => 'Level block', 'description' => str_repeat('A flat, cleared block ready to build on. ', 3), 'price_display' => '$450,000', 'street_name' => 'Hill Rd']);
        $details = collect(app(ListingChecks::class)->run($land))->firstWhere('key', 'details');
        $this->assertSame('Missing: land size', $details['detail']); // no bedrooms needed on land

        $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/edit")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('listing.missing', fn ($m) => str_contains((string) $m, 'headline')));
    }
}
