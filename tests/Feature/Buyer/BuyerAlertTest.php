<?php

namespace Tests\Feature\Buyer;

use App\Domain\Buyer\Matching\DemandCounter;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Buyer\Notifications\ConfirmBuyerAlert;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\NearbySuburbs;
use App\Domain\Shared\Consent\Consent;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Domain\Valuation\Models\SuburbMedian;
use App\Domain\Valuation\PropertyType;
use App\Models\User;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BuyerAlertTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSE = 'http://homes.soldly.test';

    private Suburb $seaview;

    private Suburb $nextDoor;

    private Suburb $farAway;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['soldly.domains.house' => 'homes.soldly.test', 'valuation.estimators' => ['suburb_median'], 'valuation.address.driver' => 'suburbs']);
        $this->seed(StorefrontSeeder::class);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC', 'latitude' => '-37.8000000', 'longitude' => '145.0000000']);
        $this->nextDoor = Suburb::factory()->create(['name' => 'Hillcrest', 'postcode' => '3998', 'state' => 'VIC', 'latitude' => '-37.8200000', 'longitude' => '145.0200000']);
        $this->farAway = Suburb::factory()->create(['name' => 'Faraway', 'postcode' => '3500', 'state' => 'VIC', 'latitude' => '-36.0000000', 'longitude' => '143.0000000']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $suburbs
     */
    private function search(array $attributes = [], array $suburbs = [], bool $live = true): BuyerSearch
    {
        $search = BuyerSearch::query()->create([
            'user_id' => User::factory()->create()->id,
            'property_types' => [],
            'token' => Str::random(48),
            'confirmed_at' => $live ? now() : null,
            ...$attributes,
        ]);
        $search->suburbs()->sync($suburbs === [] ? [$this->seaview->id] : $suburbs);

        return $search;
    }

    public function test_nearby_suburbs_are_found_by_distance(): void
    {
        $ids = app(NearbySuburbs::class)->ids($this->seaview, 5);

        $this->assertEqualsCanonicalizing([$this->seaview->id, $this->nextDoor->id], $ids);
        $this->assertEqualsCanonicalizing([$this->seaview->id], app(NearbySuburbs::class)->ids($this->seaview, 1));
    }

    public function test_counts_live_matching_buyers_in_and_near_the_suburb(): void
    {
        $this->search();
        $this->search([], [$this->nextDoor->id]);
        $this->search(['property_types' => ['house'], 'min_price' => 800000, 'max_price' => 1200000, 'min_bedrooms' => 3]);
        $this->search(['property_types' => ['unit']]);                 // wrong type
        $this->search(['max_price' => 700000]);                         // too cheap
        $this->search(['min_bedrooms' => 5]);                           // too few bedrooms
        $this->search([], [$this->farAway->id]);                        // too far
        $this->search([], [], false);                                   // not confirmed
        $this->search(['stopped_at' => now()]);                         // stopped

        $count = app(DemandCounter::class)->forProperty($this->seaview, PropertyType::House, 3, 1_000_000)['total'];

        $this->assertSame(3, $count);
    }

    public function test_one_buyer_with_several_alerts_counts_once(): void
    {
        $first = $this->search();
        $this->search(['user_id' => $first->user_id]);

        $this->assertSame(1, app(DemandCounter::class)->forProperty($this->seaview, PropertyType::House, null, null)['total']);
    }

    public function test_small_counts_are_not_shown_as_a_number(): void
    {
        $this->search();
        $this->search();
        $counter = app(DemandCounter::class);

        $this->assertSame(['count' => null, 'strong' => null, 'partial' => null, 'threshold' => 3, 'hint' => null], $counter->forDisplay($this->seaview, PropertyType::House, null, null));

        $this->search();
        $this->assertSame(['count' => 3, 'strong' => 3, 'partial' => null, 'threshold' => 3, 'hint' => null], $counter->forDisplay($this->seaview, PropertyType::House, null, null));
    }

    public function test_estimate_result_shows_the_buyer_count_and_alert_link(): void
    {
        SuburbMedian::query()->create(['suburb_id' => $this->seaview->id, 'property_type' => 'house', 'median_price' => 1_000_000, 'period_end' => now()->subMonth()->toDateString(), 'source' => 'Test']);
        $this->search();
        $this->search();
        $this->search();
        $this->post(self::HOUSE.'/estimate', ['address_ref' => 'suburb:'.$this->seaview->id, 'property_type' => 'house']);
        $estimate = PriceEstimate::query()->sole();

        $this->get(self::HOUSE.'/estimate/'.$estimate->public_id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('buyers.count', 3)
            ->where('alertsUrl', '/buyer-alerts?suburb='.$this->seaview->id));
    }

    public function test_a_buyer_can_create_an_alert_and_confirm_it(): void
    {
        $this->get(self::HOUSE.'/buyer-alerts?suburb='.$this->seaview->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('storefront/buyer-alerts')
            ->where('initialSuburbs.0.label', 'Seaview VIC 3999'));

        $this->post(self::HOUSE.'/buyer-alerts', [
            'name' => 'Mia Buyer', 'email' => 'Mia@Example.test',
            'suburb_ids' => [$this->seaview->id, $this->nextDoor->id],
            'property_types' => ['house', 'townhouse'], 'min_price' => 700000, 'max_price' => 1200000, 'min_bedrooms' => 3,
            'consent' => '1',
        ])->assertSessionHas('status', 'buyer-alert-check-email');

        $search = BuyerSearch::query()->sole();
        $user = User::query()->where('email', 'mia@example.test')->sole();
        $this->assertSame($user->id, $search->user_id);
        $this->assertFalse($search->isLive());
        $this->assertCount(2, $search->suburbs);
        Notification::assertSentTo($user, ConfirmBuyerAlert::class);
        $this->assertSame(0, app(DemandCounter::class)->forProperty($this->seaview, PropertyType::House, 3, 1_000_000)['total']);

        $this->get(self::HOUSE.'/buyer-alerts/'.$search->token.'/confirm')->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'confirmed'));

        $this->assertTrue($search->refresh()->isLive());
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $this->assertSame('buyer_alerts', Consent::query()->sole()->purpose);
        $this->assertSame(1, app(DemandCounter::class)->forProperty($this->seaview, PropertyType::House, 3, 1_000_000)['total']);

        $this->get(self::HOUSE.'/buyer-alerts/'.$search->token.'/stop')->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'stopped'));
        $this->assertFalse($search->refresh()->isLive());
        $this->assertNotNull(Consent::query()->sole()->withdrawn_at);
    }

    public function test_signed_in_verified_buyers_skip_the_confirmation_email(): void
    {
        $user = User::factory()->create(['email' => 'mia@example.test']);

        $this->actingAs($user)->post(self::HOUSE.'/buyer-alerts', [
            'name' => 'Mia', 'email' => 'mia@example.test', 'suburb_ids' => [$this->seaview->id], 'consent' => '1',
        ])->assertSessionHas('status', 'buyer-alert-saved');

        $this->assertTrue(BuyerSearch::query()->sole()->isLive());
        Notification::assertNothingSent();
    }

    public function test_alerts_are_validated(): void
    {
        $this->post(self::HOUSE.'/buyer-alerts', [
            'name' => '', 'email' => 'nope', 'suburb_ids' => [], 'property_types' => ['castle'],
            'min_price' => 900000, 'max_price' => 500000,
        ])->assertSessionHasErrors(['name', 'email', 'suburb_ids', 'property_types.0', 'max_price', 'consent']);

        $this->post(self::HOUSE.'/buyer-alerts', ['name' => 'A', 'email' => 'a@example.test', 'suburb_ids' => [999999], 'consent' => '1'])
            ->assertSessionHasErrors('suburb_ids.0');
    }

    public function test_suburb_suggestions_and_storefront_only(): void
    {
        $this->getJson(self::HOUSE.'/suburb-suggestions?q=seav')->assertJsonPath('data.0.label', 'Seaview VIC 3999');
        $this->get('http://localhost/buyer-alerts')->assertNotFound();
    }
}
