<?php

namespace Tests\Feature\Sale;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Models\Contact;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Results\SaleResults;
use App\Domain\Sale\Results\SaleReview;
use App\Domain\Sale\Results\SaleReviewPosted;
use App\Domain\Sale\Results\SaleReviewRequest;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 17.2: published, verified results and reviews. */
class SaleResultsTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSE = 'http://homes.soldly.test';

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-02-01 10:00', 'Australia/Sydney'));
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Sam Seller', 'email' => 'sam@example.test']);
    }

    /**
     * A sale recorded in SoldSolo: listed $days before going unconditional at $price against a first guide.
     *
     * @param  array<string, mixed>  $listing
     */
    private function sale(int $days, int $price, int $guideMin, ?int $guideMax = null, ?int $agencyId = null, string $status = 'unconditional', array $listing = []): Sale
    {
        $model = Listing::factory()->create(['agency_id' => $agencyId, 'seller_id' => $agencyId === null ? $this->seller->id : null, 'status' => ListingStatus::Sold,
            'listing_type' => ListingType::Sale, 'state' => 'NSW', 'suburb_name' => 'Manly', 'listed_at' => now()->subDays($days + 10), 'first_price_min' => $guideMin,
            'first_price_max' => $guideMax, ...$listing]);

        return Sale::query()->create(['listing_id' => $model->id, 'agency_id' => $agencyId, 'state' => 'NSW', 'price_cents' => $price * 100, 'status' => $status,
            'unconditional_at' => now()->subDays(10), 'settled_at' => $status === 'settled' ? now()->subDays(2) : null]);
    }

    public function test_results_only_show_from_five_real_sales_and_say_what_they_are_based_on(): void
    {
        foreach ([[20, 1000000, 1000000], [30, 990000, 950000, 1050000], [40, 1100000, 1000000]] as $s) {
            $this->sale(...$s);
        }
        $this->sale(10, 500000, 500000, listing: ['listing_type' => ListingType::Rental]); // rentals don't count
        $this->sale(10, 500000, 500000, status: 'fell_through'); // nor sales that fell through
        $this->sale(10, 500000, 500000, agencyId: Agency::factory()->create()->id); // nor an agency's

        $results = app(SaleResults::class);
        $this->assertFalse($results->for(null)['ready']);
        $this->assertSame(3, $results->for(null)['count']);
        $this->get(self::HOUSE.'/results')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/results')
            ->where('results.ready', false)->where('results.count', 3));

        $this->sale(70, 800000, 800000);
        $this->sale(50, 1200000, 1200000);
        $results->forget(null);
        $r = $results->for(null);
        $this->assertTrue($r['ready']);
        $this->assertSame(5, $r['count']);
        $this->assertSame(40, $r['median_days']); // 20, 30, 40, 50, 70
        $this->assertSame(100.0, $r['price_vs_guide']); // 100, 99, 110, 100, 100
        $this->assertSame(80, $r['on_time']); // 4 of 5 within 60 days
        $this->assertSame((int) round(1000000 * 100 * 0.022) + 400000, $r['saved_median_cents']);
        $this->assertSame(5, $r['saved_count']);

        $this->get(self::HOUSE.'/results')->assertInertia(fn (AssertableInertia $page) => $page->where('results.ready', true)->where('private', true)
            ->where('storefront.has_results', true));
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active]);
        $this->assertSame(['name' => 'SoldSolo', 'median_days' => 40, 'count' => 5, 'rating' => null, 'reviews' => 0, 'ready' => true], app(PublicListings::class)->page($listing)['track_record']);
    }

    public function test_the_first_price_guide_is_kept_when_a_listing_first_goes_live(): void
    {
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Draft, 'listed_at' => null,
            'price_min' => 900000, 'price_max' => 950000, 'first_price_min' => null]);
        $listing->moveTo(ListingStatus::Active);
        $listing->forceFill(['price_min' => 850000, 'price_max' => 900000])->save();
        $listing->moveTo(ListingStatus::Withdrawn);
        $listing->moveTo(ListingStatus::Active);
        $this->assertSame([900000, 950000], [$listing->refresh()->first_price_min, $listing->first_price_max]);
    }

    public function test_sellers_and_buyers_review_after_settlement_and_the_agency_replies(): void
    {
        $agency = Agency::factory()->create(['name' => 'Northbank Realty']);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $vendor = User::factory()->create(['name' => 'Vera Vendor', 'email' => 'vera@example.test']);
        $buyer = Contact::query()->create(['agency_id' => $agency->id, 'name' => 'Bea Buyer', 'email' => 'bea@example.test', 'kind' => 'buyer']);
        $sale = $this->sale(30, 900000, 900000, agencyId: $agency->id, status: 'settled');
        $sale->listing->forceFill(['seller_id' => $vendor->id])->save();
        $sale->forceFill(['buyer_contact_id' => $buyer->id])->save();

        $urls = [];
        $this->artisan('soldly:reviews:ask')->expectsOutputToContain('Review requests sent: 2.')->assertSuccessful();
        Notification::assertSentTo(new AnonymousNotifiable, SaleReviewRequest::class, function (SaleReviewRequest $n, array $c, AnonymousNotifiable $to) use (&$urls) {
            $urls[$to->routes['mail']] = $n->url;

            return true;
        });
        $this->assertSame(['vera@example.test', 'bea@example.test'], array_keys($urls));
        $this->artisan('soldly:reviews:ask')->expectsOutputToContain('Review requests sent: 0.'); // never twice

        $path = (string) parse_url($urls['vera@example.test'], PHP_URL_PATH);
        $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('reviews/write')->where('subject', 'Northbank Realty')->where('done', false));
        $this->post($path, ['rating' => 0])->assertSessionHasErrors('rating');
        $this->post($path, ['rating' => 2, 'text' => 'Slow to return calls, but the price was good.', 'name' => 'Vera Vendor'])->assertSessionHasNoErrors();
        $this->post($path, ['rating' => 5])->assertSessionHasErrors('rating'); // already sent
        Notification::assertSentTo($principal, SaleReviewPosted::class);

        $review = SaleReview::query()->where('role', 'seller')->sole();
        $this->assertSame(['live', 2, 'Vera V.'], [$review->status, $review->rating, $review->displayName()]);
        $this->assertSame(2.0, app(SaleResults::class)->for($agency->id)['rating']);

        // The agency replies and reports; the review stays up until SoldSolo decides.
        $this->actingAs($principal)->get('/agency/reviews')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agency/reviews')
            ->where('reviews.0.name', 'Vera V.')->where('asked', 1));
        $this->actingAs($principal)->post("/agency/reviews/{$review->id}/reply", ['reply' => 'Thanks Vera, we have changed how we return calls.'])->assertSessionHasNoErrors();
        $this->actingAs($principal)->post("/agency/reviews/{$review->id}/report", ['reason' => 'bad'])->assertSessionHasErrors('reason');
        $this->actingAs($principal)->post("/agency/reviews/{$review->id}/report", ['reason' => 'It is negative and we do not like it.'])->assertSessionHasNoErrors();
        $this->assertSame('live', $review->refresh()->status);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/trust')->assertInertia(fn (AssertableInertia $page) => $page->where('sale_reviews.reported.0.id', $review->id));
        $this->actingAs($admin)->post("/admin/trust/reviews/{$review->id}", ['decision' => 'remove'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/admin/trust/reviews/{$review->id}", ['decision' => 'keep'])->assertSessionHasNoErrors();
        $this->assertSame(['live', null], [$review->refresh()->status, $review->reported_at]);

        // Another agency can't touch it.
        $other = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Principal)->create();
        $this->actingAs($other)->post("/agency/reviews/{$review->id}/reply", ['reply' => 'Hi'])->assertNotFound();

        // The buyer who hasn't answered gets one reminder a week later.
        $this->travel(8)->days();
        $this->artisan('soldly:reviews:ask');
        $this->assertNotNull(SaleReview::query()->where('role', 'buyer')->sole()->reminded_at);
        $this->get($path)->assertInertia(fn (AssertableInertia $page) => $page->where('done', true));
    }

    public function test_soldly_replies_to_private_sale_reviews_and_can_remove_one_that_breaks_the_rules(): void
    {
        $sale = $this->sale(30, 900000, 900000, status: 'settled');
        $this->artisan('soldly:reviews:ask');
        $review = SaleReview::query()->sole();
        $review->forceFill(['status' => 'live', 'rating' => 5, 'text' => 'Easy. Call 0400 000 000 for my plumber.', 'submitted_at' => now()])->save();

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/trust')->assertInertia(fn (AssertableInertia $page) => $page->where('sale_reviews.soldly.0.id', $review->id));
        $this->actingAs($admin)->post("/admin/trust/reviews/{$review->id}/reply", ['reply' => 'Thanks Sam!'])->assertSessionHasNoErrors();
        $this->get(self::HOUSE.'/results')->assertInertia(fn (AssertableInertia $page) => $page->where('reviews.0.reply', 'Thanks Sam!')->where('reviews.0.verified', true));
        $this->assertStringContainsString('"aggregateRating"', (string) $this->get(self::HOUSE.'/results')->getContent());

        // After a storefront request, relative test URLs keep its host: say the platform's.
        $this->actingAs($admin)->post("http://localhost/admin/trust/reviews/{$review->id}", ['decision' => 'remove', 'reason' => 'Advertising someone else\'s phone number.'])->assertRedirect();
        $this->assertSame('removed', $review->refresh()->status);
        $this->get(self::HOUSE.'/results')->assertInertia(fn (AssertableInertia $page) => $page->has('reviews', 0));
        $this->assertSame($sale->id, $review->refresh()->sale_id);
    }
}
