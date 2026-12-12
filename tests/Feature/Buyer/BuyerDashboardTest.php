<?php

namespace Tests\Feature\Buyer;

use App\Domain\Buyer\Models\BuyerInvitation;
use App\Domain\Buyer\Models\BuyerProfile;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Buyer\Models\MatchScore;
use App\Domain\Buyer\Models\SavedHome;
use App\Domain\Contact\Models\Contact;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Inspection\MobileVerification;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Offer\Models\Offer;
use App\Domain\Sale\Sales;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Verification\BuyerIdentity;
use App\Domain\Verification\Models\FinanceProof;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BuyerDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private Suburb $seaview;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Australia/Sydney'));
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test']);
        Notification::fake();
        $this->seed([SellerPackageSeeder::class, AgencyPlanSeeder::class]);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC', 'latitude' => '-37.8000000', 'longitude' => '145.0000000']);
        $this->buyer = User::factory()->create(['name' => 'Bea Buyer', 'email' => 'bea@buyer.test']);
        $this->mock(MobileVerification::class, function ($mock): void {
            $mock->shouldReceive('check')->andReturnUsing(fn (string $phone, string $code) => $code === '123456');
            $mock->shouldReceive('send')->andReturn('sms');
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $attributes */
    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create([
            'agency_id' => null, 'seller_id' => User::factory()->create()->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDay(),
            'sale_method' => SaleMethod::PrivateTreaty, 'suburb_id' => $this->seaview->id, 'suburb_name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC',
            'latitude' => '-37.8000000', 'longitude' => '145.0000000', 'property_type' => 'house', 'price_min' => 1_000_000, 'price_max' => 1_000_000,
            'price_display' => '$1,000,000', 'bedrooms' => 3, 'features' => ['swimming_pool'],
            'seller_package_id' => SellerPackage::query()->where('slug', 'plus')->value('id'),
            ...$attributes,
        ]);
    }

    private function search(): BuyerSearch
    {
        $search = BuyerSearch::query()->create(['user_id' => $this->buyer->id, 'property_types' => ['house'], 'max_price' => 1_200_000, 'token' => Str::random(48), 'confirmed_at' => now()->subDay(),
            'storefront_id' => Storefront::query()->value('id')]);
        $search->suburbs()->sync([$this->seaview->id]);

        return $search;
    }

    private function offer(Listing $listing): Offer
    {
        $this->post('http://homes.soldly.test'.app(PublicListings::class)->path($listing).'/offers', [
            'name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'phone' => '0412 345 678', 'code' => '123456', 'understood' => true,
            'price' => 980000, 'deposit_percent' => 10, 'settlement_days' => 42, 'conditions' => [], 'buyer_names' => ['Bea Buyer'],
        ])->assertRedirect();

        return Offer::query()->latest('id')->firstOrFail();
    }

    public function test_new_matches_are_strongest_first_with_reasons_and_leave_out_saved_homes(): void
    {
        $search = $this->search();
        $strong = $this->listing();
        $weaker = $this->listing(['price_min' => 1_300_000, 'price_max' => 1_300_000, 'listed_at' => now()->subDays(20)]);
        $savedOne = $this->listing();
        $this->artisan('soldly:outbox:dispatch')->assertSuccessful();
        SavedHome::query()->create(['user_id' => $this->buyer->id, 'listing_id' => $savedOne->id, 'last_change' => 'The price is now $990,000 (was $1,000,000)']);
        $this->assertSame(3, MatchScore::query()->where('buyer_search_id', $search->id)->count());

        $this->actingAs($this->buyer)->get('/buyer')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/buyer/home')
            ->has('matches', 2)
            ->where('matches.0.id', $strong->public_id)
            ->where('matches.0.strength', 'Strong match')
            ->where('matches.0.new', true)
            ->where('matches.0.reasons', fn ($reasons) => collect($reasons)->contains('In Seaview'))
            ->where('matches.1.id', $weaker->public_id)
            ->where('matches.1.new', false)
            ->where('saved_count', 1)
            ->where('saved.0.change', 'The price is now $990,000 (was $1,000,000)')
            ->where('searches', 1));
    }

    public function test_the_next_step_puts_the_most_urgent_thing_first(): void
    {
        $listing = $this->listing(['street_number' => '12', 'street_name' => 'Ocean St']);
        $offer = $this->offer($listing);
        $offer->forceFill(['awaiting' => 'buyer', 'status' => 'countered'])->save();
        $contact = Contact::query()->findOrFail($offer->contact_id);
        $start = Carbon::parse('2026-12-11 10:15', 'Australia/Sydney');
        $inspectionId = DB::table('inspections')->insertGetId(['listing_id' => $listing->id, 'type' => 'open_home', 'starts_at' => $start->copy()->utc(),
            'ends_at' => $start->copy()->addMinutes(30)->utc(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('inspection_bookings')->insert(['inspection_id' => $inspectionId, 'contact_id' => $contact->id, 'token' => str_repeat('b', 40), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('disclosure_links')->insert(['listing_id' => $listing->id, 'token_hash' => hash('sha256', 'd'), 'token_encrypted' => Crypt::encryptString(str_repeat('d', 40)),
            'name' => 'Bea', 'email' => 'bea@buyer.test', 'mobile' => '+61412345678', 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->buyer)->get('/buyer')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('next', 3)
            ->where('next.0.text', 'The seller answered your offer on '.$listing->displayAddress().'. Your turn.')
            ->where('next.0.url', '/offers/'.$offer->token)
            ->where('next.1.text', 'Read the documents for '.$listing->displayAddress().' before you sign')
            ->where('next.2.text', 'Inspection tomorrow at 10:15am: '.$listing->displayAddress())
            ->where('offers.0.your_turn', true)
            ->has('inspections', 1)
            ->where('inspections.0.calendar', '/inspection-bookings/'.str_repeat('b', 40).'.ics')
            ->where('paperwork.documents', 1));
    }

    public function test_an_expiring_pre_approval_and_homes_sent_by_sellers_show_up(): void
    {
        BuyerProfile::query()->create(['user_id' => $this->buyer->id, 'mobile' => '+61412345678', 'mobile_verified_at' => now()]);
        $contact = new Contact(['email' => 'bea@buyer.test', 'mobile' => '+61412345678']);
        $keys = BuyerIdentity::keys($contact);
        $offer = $this->offer($this->listing());
        FinanceProof::query()->create(['offer_id' => $offer->id, 'mobile_hash' => $keys['mobile_hash'], 'kind' => 'preapproval', 'status' => 'read',
            'lender' => 'Westpac', 'expires_on' => now()->addDays(9)->toDateString()]);
        $listing = $this->listing(['status' => ListingStatus::Draft]);
        BuyerInvitation::query()->create(['listing_id' => $listing->id, 'user_id' => $this->buyer->id, 'kind' => 'preview', 'score' => 88, 'reasons' => ['In Seaview'],
            'token' => Str::random(32), 'sent_at' => now()->subHour()]);

        $this->actingAs($this->buyer)->get('/buyer')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('next.0.text', 'Your pre-approval expires in 9 days. Ask your lender to extend it.')
            ->where('next.1.text', 'A seller in Seaview is showing you their home before it lists')
            ->where('homes_for_you.0.kind', 'preview')
            ->where('homes_for_you.0.new', true)
            ->where('readiness.1.done', true)
            ->where('readiness.3.done', true)
            ->where('readiness.4.done', false));
    }

    public function test_steps_to_settlement_follow_the_sale(): void
    {
        $listing = $this->listing();
        $offer = $this->offer($listing);
        app(Sales::class)->open($offer);

        $this->actingAs($this->buyer)->get('/buyer')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('settlement', 1)
            ->where('settlement.0.status', 'Offer accepted, contract not signed yet') // Sprint 26.3
            ->where('settlement.0.done', 0)
            ->where('settlement.0.total', fn ($total) => $total > 0)
            ->where('settlement.0.url', '/offers/'.$offer->token));
    }

    public function test_search_inside_the_account_ranks_by_match_and_saves_as_an_alert(): void
    {
        $best = $this->listing(['bedrooms' => 4]);
        $over = $this->listing(['price_min' => 1_250_000, 'price_max' => 1_250_000]);
        $this->listing(['property_type' => 'unit']);

        $this->actingAs($this->buyer)->get('/buyer/search')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/buyer/search')->where('total', 0));
        $this->get('/buyer/search?'.http_build_query(['suburb_ids' => [$this->seaview->id], 'property_types' => ['house'], 'max_price' => 1_200_000, 'min_bedrooms' => 3]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('total', 2)
                ->where('results.0.id', $best->public_id)
                ->where('results.1.id', $over->public_id)
                ->where('results.1.reasons', fn ($reasons) => collect($reasons)->contains('Just over your budget'))
                ->where('query.suburbs.0.label', 'Seaview VIC 3999'));

        $this->post('/buyer/alerts', ['suburb_ids' => [$this->seaview->id], 'property_types' => ['house'], 'max_price' => '1200000', 'min_bedrooms' => '3', 'frequency' => 'instant', 'channels' => ['email']])
            ->assertSessionHas('status');
        $this->assertSame(1, BuyerSearch::query()->where('user_id', $this->buyer->id)->count());
    }
}
