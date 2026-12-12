<?php

namespace Tests\Feature\Listing;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Models\Contact;
use App\Domain\Listing\Coach\Models\ListingCoachCheck;
use App\Domain\Listing\Coach\Notifications\CoachWeekly;
use App\Domain\Listing\Coach\Notifications\StaleListingAlert;
use App\Domain\Listing\Coach\PriceSpeedCoach;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\Notifications\SellerWeeklyReport;
use App\Domain\Marketplace\SellerReports;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Sprint 16.1: the price and speed coach. */
class PriceCoachTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-14 08:00', 'Australia/Sydney')); // a Monday
        $this->seller = User::factory()->create(['name' => 'Kate Seller']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function listing(array $attributes = [], int $days = 20): Listing
    {
        return Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'suburb_name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW',
            'price_min' => 1000000, 'price_max' => 1100000, 'price_display' => '$1m - $1.1m', 'listed_at' => now()->subDays($days), 'listing_score' => 85, ...$attributes]);
    }

    private function views(Listing $listing, int $perDay, int $days = 28): void
    {
        for ($d = 0; $d < $days; $d++) {
            DB::table('listing_views')->insert(['listing_id' => $listing->id, 'date' => now('Australia/Sydney')->subDays($d)->toDateString(), 'views' => $perDay]);
        }
    }

    private function enquiries(Listing $listing, int $count, int $daysAgo = 2): void
    {
        for ($i = 0; $i < $count; $i++) {
            DB::table('enquiries')->insert(['listing_id' => $listing->id, 'source' => 'soldly', 'status' => 'new', 'name' => 'Buyer '.$i, 'email' => 'b'.(++$this->n).'@example.test',
                'received_at' => now()->subDays($daysAgo)->subMinutes($i), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function inspection(Listing $listing, bool $upcoming = true): Inspection
    {
        $at = $upcoming ? now()->addDays(5) : now()->subDays(3);

        return Inspection::query()->create(['listing_id' => $listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30)]);
    }

    private function feedback(Listing $listing, string $price): void
    {
        $inspection = Inspection::query()->where('listing_id', $listing->id)->where('starts_at', '<', now())->first() ?? $this->inspection($listing, false);
        $contact = Contact::query()->create(['owner_user_id' => $this->seller->id, 'name' => 'Visitor '.(++$this->n), 'email' => "v{$this->n}@example.test", 'kind' => 'buyer', 'source' => 'open home']);
        DB::table('inspection_attendances')->insert(['listing_id' => $listing->id, 'inspection_id' => $inspection->id, 'contact_id' => $contact->id, 'method' => 'kiosk', 'feedback_token' => Str::random(40),
            'feedback' => json_encode(['opinion' => 'like', 'price' => $price]), 'checked_in_at' => now()->subDays(3), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function offer(Listing $listing, int $price, string $status = 'submitted'): void
    {
        $contact = Contact::query()->create(['owner_user_id' => $this->seller->id, 'name' => 'Offerer '.(++$this->n), 'email' => "o{$this->n}@example.test", 'kind' => 'buyer', 'source' => 'offer']);
        $offer = Offer::query()->create(['token' => Str::random(40), 'listing_id' => $listing->id, 'owner_user_id' => $this->seller->id, 'contact_id' => $contact->id, 'status' => $status]);
        $version = OfferVersion::query()->create(['offer_id' => $offer->id, 'number' => 1, 'made_by' => 'buyer', 'price_cents' => $price * 100]);
        $offer->forceFill(['current_version_id' => $version->id])->save();
    }

    /** @return list<Listing> three similar homes in the suburb, each with steady views and enquiries */
    private function similarHomes(int $viewsPerDay = 30, int $enquiriesPerWeek = 4): array
    {
        $out = [];
        foreach ([950000, 1020000, 1080000] as $price) {
            $other = $this->listing(['seller_id' => User::factory()->create()->id, 'price_min' => $price]);
            $this->views($other, $viewsPerDay);
            foreach ([2, 9, 16, 23] as $daysAgo) {
                $this->enquiries($other, $enquiriesPerWeek, $daysAgo);
            }
            $out[] = $other;
        }

        return $out;
    }

    public function test_open_offers_come_first(): void
    {
        $listing = $this->listing();
        $this->inspection($listing);
        $this->offer($listing, 880000);

        $check = app(PriceSpeedCoach::class)->check($listing);

        $this->assertSame('answer_offers', $check->recommendation);
        $this->assertStringContainsString('12% under the bottom of your price guide', implode(' ', $check->reasons));
    }

    public function test_buyers_saying_the_price_is_too_high_leads_to_a_price_review_without_suggesting_a_price(): void
    {
        $listing = $this->listing();
        $this->inspection($listing);
        foreach (['too_high', 'too_high', 'too_high', 'about_right'] as $opinion) {
            $this->feedback($listing, $opinion);
        }

        $check = app(PriceSpeedCoach::class)->check($listing);

        $this->assertSame('review_price', $check->recommendation);
        $reasons = implode(' ', $check->reasons);
        $this->assertStringContainsString('3 of the 4 people who gave feedback said the price seems too high', $reasons);
        $this->assertStringContainsString('underquoting', $reasons);
        $this->assertStringNotContainsString('$', $reasons.$check->headline); // never names a price
    }

    public function test_low_views_against_similar_homes_means_refresh_the_listing(): void
    {
        $this->similarHomes(viewsPerDay: 30);
        $listing = $this->listing();
        $this->inspection($listing);
        $this->views($listing, 5);

        $check = app(PriceSpeedCoach::class)->check($listing);

        $this->assertSame('refresh_listing', $check->recommendation);
        $this->assertSame(3, $check->benchmark['similar']);
        $this->assertSame('Manly', $check->benchmark['area']);
        $this->assertEquals(210, $check->benchmark['views_week']);
        $this->assertStringContainsString('Similar homes in Manly average 210 a week (3 homes on SoldSolo)', implode(' ', $check->reasons));
        $this->assertCount(3, $check->figures['trend']); // on the market 20 days: three weeks, none before it listed (Sprint 26.4)
        $this->assertCount(6, app(PriceSpeedCoach::class)->figures($this->listing([], days: 60), now())['trend']);
    }

    public function test_one_enquiry_reads_as_one_and_an_accepted_offer_turns_the_coach_to_settlement(): void
    {
        $this->similarHomes(viewsPerDay: 20, enquiriesPerWeek: 2);
        $listing = $this->listing();
        $this->views($listing, 22);
        $this->enquiries($listing, 1);
        $this->inspection($listing);
        $this->assertStringContainsString('You had 1 enquiry last week.', implode(' ', app(PriceSpeedCoach::class)->check($listing)->reasons));

        $listing->forceFill(['status' => ListingStatus::UnderOffer])->save();
        $check = app(PriceSpeedCoach::class)->check($listing);
        $this->assertSame('under_offer', $check->recommendation);
        $this->assertStringContainsString('Legal and documents', implode(' ', $check->reasons));
    }

    public function test_no_open_homes_means_add_inspections_and_on_track_means_hold(): void
    {
        $this->similarHomes(viewsPerDay: 20, enquiriesPerWeek: 2);
        $listing = $this->listing();
        $this->views($listing, 22);
        $this->enquiries($listing, 2);
        $this->assertSame('add_inspections', app(PriceSpeedCoach::class)->check($listing)->recommendation);

        $this->inspection($listing);
        $check = app(PriceSpeedCoach::class)->check($listing);
        $this->assertSame('hold', $check->recommendation);
        $this->assertSame(1, ListingCoachCheck::query()->where('listing_id', $listing->id)->count()); // one check per week, updated
    }

    public function test_five_weeks_without_an_offer_means_get_help(): void
    {
        $listing = $this->listing([], days: 40);
        $this->inspection($listing);

        $this->assertSame('get_help', app(PriceSpeedCoach::class)->check($listing)->recommendation);
    }

    public function test_the_weekly_run_and_the_monday_report(): void
    {
        $own = $this->listing(); // SoldSolo's storefront: the coach goes into the weekly report
        $this->inspection($own);
        $agency = Agency::factory()->create(['status' => AgencyStatus::Active]);
        $agencySeller = User::factory()->create();
        $agencyRun = $this->listing(['agency_id' => $agency->id, 'seller_id' => $agencySeller->id]); // agency-run private sale: its own email
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $agencyListing = $this->listing(['agency_id' => $agency->id, 'seller_id' => null, 'lead_agent_id' => $agent->id]); // shown to the agent only

        $this->artisan('soldly:coach')->assertSuccessful();

        $this->assertSame(3, ListingCoachCheck::query()->count());
        Notification::assertSentTo($agencySeller, CoachWeekly::class);
        Notification::assertSentTimes(CoachWeekly::class, 1);

        app(SellerReports::class)->sendWeekly();
        Notification::assertSentTo($this->seller, SellerWeeklyReport::class, function (SellerWeeklyReport $n) {
            $lines = implode("\n", $n->toMail($this->seller)->introLines);

            return str_contains($lines, '**Hold steady:** You\'re on track: hold steady this week.') && ! str_contains($lines, 'Our suggestion:');
        });

        $this->actingAs($agent)->get('/agent/listings')->assertOk()->assertInertia(fn ($page) => $page->where('listings.0.coach.recommendation', fn ($r) => is_string($r)));
        $this->assertNotNull($agencyRun->id);
        $this->assertNotNull($agencyListing->id);
    }

    public function test_stale_alerts_go_once_at_day_21_and_again_at_day_35(): void
    {
        $listing = $this->listing([], days: 22);
        $this->inspection($listing);
        $this->enquiries($listing, 3, 10); // the week before last

        $this->artisan('soldly:coach --alerts')->assertSuccessful();
        $this->artisan('soldly:coach --alerts')->assertSuccessful();
        Notification::assertSentToTimes($this->seller, StaleListingAlert::class, 1);

        $this->travel(14)->days();
        $this->artisan('soldly:coach --alerts')->assertSuccessful();
        Notification::assertSentToTimes($this->seller, StaleListingAlert::class, 2);

        $fresh = $this->listing([], days: 25);
        $this->enquiries($fresh, 5, 1); // enquiries rising: no alert
        $this->offer($fresh, 1000000, 'declined');
        $this->artisan('soldly:coach --alerts');
        $this->assertSame(0, DB::table('listing_coach_alerts')->where('listing_id', $fresh->id)->count());
    }

    public function test_sellers_and_agents_can_check_now_but_only_their_own_listings(): void
    {
        $listing = $this->listing();

        $this->actingAs($this->seller)->post("/seller/listings/{$listing->public_id}/coach")->assertRedirect()->assertSessionHas('status', 'Checked just now.');
        $this->actingAs($this->seller)->get('/seller')->assertOk()->assertInertia(fn ($page) => $page->where('listings.0.coach.recommendation', 'add_inspections'));

        $other = User::factory()->create();
        $this->listing(['seller_id' => $other->id]);
        $this->actingAs($other)->post("/seller/listings/{$listing->public_id}/coach")->assertNotFound();
    }
}
