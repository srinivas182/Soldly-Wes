<?php

namespace Tests\Feature\Buyer;

use App\Domain\Agency\Models\Agency;
use App\Domain\Buyer\Matching\ListingMatcher;
use App\Domain\Buyer\Models\AlertDelivery;
use App\Domain\Buyer\Models\BuyerProfile;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Buyer\Models\PushSubscription;
use App\Domain\Buyer\Models\SavedHome;
use App\Domain\Buyer\Notifications\KeepSearchPrompt;
use App\Domain\Buyer\Notifications\NewHomesAlert;
use App\Domain\Buyer\Notifications\SavedHomeChanged;
use App\Domain\Buyer\Push\WebPush;
use App\Domain\Buyer\Push\WebPushChannel;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class AlertsTest extends TestCase
{
    use RefreshDatabase;

    private Suburb $seaview;

    private Suburb $hillcrest;

    private Suburb $faraway;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Australia/Sydney'));
        Notification::fake();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test']);
        $this->seed(StorefrontSeeder::class);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC', 'latitude' => '-37.8000000', 'longitude' => '145.0000000']);
        $this->hillcrest = Suburb::factory()->create(['name' => 'Hillcrest', 'postcode' => '3998', 'state' => 'VIC', 'latitude' => '-37.8200000', 'longitude' => '145.0200000']);
        $this->faraway = Suburb::factory()->create(['name' => 'Faraway', 'postcode' => '3500', 'state' => 'VIC', 'latitude' => '-36.0000000', 'longitude' => '143.0000000']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $suburbs
     */
    private function search(array $attributes = [], array $suburbs = [], ?User $user = null): BuyerSearch
    {
        $search = BuyerSearch::query()->create([
            'user_id' => ($user ?? User::factory()->create())->id,
            'storefront_id' => Storefront::query()->where('is_house', true)->value('id'),
            'property_types' => [],
            'token' => Str::random(48),
            'confirmed_at' => now()->subDay(),
            'frequency' => 'instant',
            ...$attributes,
        ]);
        $search->suburbs()->sync($suburbs === [] ? [$this->seaview->id] : $suburbs);

        return $search->load(['suburbs', 'storefront']);
    }

    /** @param array<string, mixed> $attributes */
    private function listing(array $attributes = [], ?Suburb $suburb = null): Listing
    {
        $suburb ??= $this->seaview;

        return Listing::factory()->create([
            'agency_id' => null, 'status' => ListingStatus::Active, 'listed_at' => now(),
            'suburb_id' => $suburb->id, 'suburb_name' => $suburb->name, 'postcode' => $suburb->postcode, 'state' => 'VIC',
            'latitude' => $suburb->latitude, 'longitude' => $suburb->longitude,
            'property_type' => 'house', 'price_min' => 1_000_000, 'price_max' => 1_100_000, 'price_display' => '$1,000,000 - $1,100,000',
            'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1, 'land_area' => '600', 'land_area_unit' => 'sqm',
            'features' => ['swimming_pool', 'dishwasher'], 'headline' => 'Family home a short walk to the beach', 'description' => 'Quiet street.',
            ...$attributes,
        ]);
    }

    private function matcher(): ListingMatcher
    {
        return app(ListingMatcher::class)->fresh();
    }

    private function dispatch(): void
    {
        $this->artisan('soldly:outbox:dispatch')->assertSuccessful();
    }

    // Matching v1

    public function test_a_home_in_the_chosen_suburb_within_budget_is_a_strong_match_with_reasons(): void
    {
        $search = $this->search(['property_types' => ['house'], 'max_price' => 1_200_000, 'min_bedrooms' => 3, 'features' => ['swimming_pool']]);
        $match = $this->matcher()->match($search, $this->listing());

        $this->assertNotNull($match);
        $this->assertGreaterThanOrEqual(90, $match->score);
        $this->assertSame('strong', $match->strength());
        $this->assertContains('In Seaview', $match->reasons);
        $this->assertContains('Within your budget', $match->reasons);
        $this->assertContains('Has swimming pool', $match->reasons);
    }

    public function test_hard_rules_exclude_rather_than_lower_the_score(): void
    {
        $search = $this->search(['property_types' => ['unit']]);
        $this->assertNull($this->matcher()->match($search, $this->listing()), 'wrong kind of home');

        $this->assertNull($this->matcher()->match($this->search(['max_price' => 800_000]), $this->listing()), 'far over budget');
        $this->assertNull($this->matcher()->match($this->search(['features' => ['tennis_court']]), $this->listing()), 'missing a must-have');
        $this->assertNull($this->matcher()->match($this->search(['min_bedrooms' => 5]), $this->listing()), 'two bedrooms short');
        $this->assertNull($this->matcher()->match($this->search(), $this->listing([], $this->faraway)), 'too far away');
        $this->assertNull($this->matcher()->match($this->search(['sale_methods' => ['auction']]), $this->listing()), 'sale method ruled out');
        $this->assertNull($this->matcher()->match($this->search(), $this->listing(['status' => ListingStatus::UnderOffer])), 'not for sale now');
    }

    public function test_near_misses_still_match_with_a_lower_score(): void
    {
        $exact = $this->matcher()->match($this->search(['max_price' => 1_200_000, 'min_bedrooms' => 3]), $this->listing());
        $over = $this->matcher()->match($this->search(['max_price' => 950_000]), $this->listing());
        $bed = $this->matcher()->match($this->search(['min_bedrooms' => 4]), $this->listing());
        $nearby = $this->matcher()->match($this->search(), $this->listing([], $this->hillcrest));

        $this->assertNotNull($exact);
        $this->assertNotNull($over);
        $this->assertContains('Just over your budget', $over->reasons);
        $this->assertLessThan($exact->score, $over->score);
        $this->assertNotNull($bed);
        $this->assertContains('3 bedrooms (you asked for 4)', $bed->reasons);
        $this->assertNotNull($nearby);
        $this->assertStringStartsWith('Near Seaview', $nearby->reasons[0]);
        $this->assertLessThan($exact->score, $nearby->score);
    }

    public function test_a_radius_search_reaches_further_and_keywords_add_reasons(): void
    {
        $far = Suburb::factory()->create(['name' => 'Ridge', 'postcode' => '3997', 'state' => 'VIC', 'latitude' => '-37.8800000', 'longitude' => '145.0000000']);
        $this->assertNull($this->matcher()->match($this->search(), $this->listing([], $far)));

        $match = $this->matcher()->match($this->search(['radius_km' => 10, 'keywords' => 'beach, garage']), $this->listing([], $far));
        $this->assertNotNull($match);
        $this->assertContains('8.9 km from Seaview', $match->reasons);
        $this->assertContains("Mentions \u{201C}beach\u{201D}", $match->reasons);
    }

    public function test_private_only_and_agency_storefront_searches_see_the_right_homes(): void
    {
        $agency = Agency::factory()->create();
        $agencyListing = $this->listing(['agency_id' => $agency->id]);

        $this->assertNull($this->matcher()->match($this->search(['private_only' => true]), $agencyListing));
        $this->assertNotNull($this->matcher()->match($this->search(), $agencyListing), 'the SoldSolo storefront sees every home');

        $storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour']);
        $agencySearch = $this->search(['storefront_id' => $storefront->id]);
        $this->assertNotNull($this->matcher()->match($agencySearch, $agencyListing));
        $this->assertNull($this->matcher()->match($agencySearch, $this->listing()), 'an agency storefront only sees its own homes');
    }

    public function test_homes_near_where_the_buyer_has_been_looking_score_higher(): void
    {
        $user = User::factory()->create();
        $search = $this->search([], [], $user);
        $before = $this->matcher()->match($search, $this->listing());
        SavedHome::query()->create(['user_id' => $user->id, 'listing_id' => $this->listing()->id]);
        $after = $this->matcher()->match($search, $this->listing());

        $this->assertNotNull($before);
        $this->assertNotNull($after);
        $this->assertGreaterThan($before->score, $after->score);
        $this->assertContains('Near homes you have looked at', $after->reasons);
    }

    // Instant alerts and digests

    public function test_a_new_listing_alerts_matching_instant_searches_once(): void
    {
        $search = $this->search(['max_price' => 1_200_000]);
        $other = $this->search(['property_types' => ['land']]);
        $listing = $this->listing();
        $this->dispatch();

        Notification::assertSentTo($search->user, NewHomesAlert::class, fn (NewHomesAlert $n) => $n->frequency === 'instant' && count($n->deliveryIds) === 1);
        Notification::assertNotSentTo($other->user, NewHomesAlert::class);
        $delivery = AlertDelivery::query()->firstOrFail();
        $this->assertSame($listing->id, $delivery->listing_id);
        $this->assertNotNull($delivery->sent_at);
        $this->assertContains('In Seaview', (array) $delivery->reasons);

        // Off the market and back: no second alert for the same search and home.
        $listing->forceFill(['status' => ListingStatus::Withdrawn])->save();
        $listing->forceFill(['status' => ListingStatus::Active])->save();
        $this->dispatch();
        Notification::assertSentToTimes($search->user, NewHomesAlert::class, 1);
        $this->assertSame(1, AlertDelivery::query()->where('kind', 'match')->count());
    }

    public function test_a_listing_approved_later_alerts_when_it_goes_live(): void
    {
        $search = $this->search();
        $listing = $this->listing(['status' => ListingStatus::PendingApproval]);
        $this->dispatch();
        Notification::assertNothingSentTo($search->user);

        $listing->forceFill(['status' => ListingStatus::Active])->save();
        $this->dispatch();
        Notification::assertSentTo($search->user, NewHomesAlert::class);
    }

    public function test_paused_searches_and_buyers_who_stopped_emails_get_nothing(): void
    {
        $paused = $this->search(['frequency' => 'off']);
        $stopped = $this->search();
        BuyerProfile::query()->create(['user_id' => $stopped->user_id, 'emails_stopped_at' => now()]);
        $unconfirmed = $this->search(['confirmed_at' => null]);
        $this->listing();
        $this->dispatch();

        Notification::assertNothingSentTo($paused->user);
        Notification::assertNothingSentTo($stopped->user);
        Notification::assertNothingSentTo($unconfirmed->user);
    }

    public function test_daily_searches_get_one_digest_strongest_first(): void
    {
        $search = $this->search(['frequency' => 'daily', 'max_price' => 1_050_000]);
        $nearby = $this->listing([], $this->hillcrest);
        $strong = $this->listing();
        $gone = $this->listing();
        $this->dispatch();
        Notification::assertNothingSentTo($search->user);
        $this->assertSame(3, AlertDelivery::query()->whereNull('sent_at')->count());

        $gone->forceFill(['status' => ListingStatus::Sold])->save();
        $this->artisan('soldly:alerts:digest', ['frequency' => 'daily'])->assertSuccessful();

        $ids = AlertDelivery::query()->whereIn('listing_id', [$strong->id, $nearby->id])->orderByDesc('score')->pluck('id')->map(fn ($id) => (int) $id)->all();
        Notification::assertSentTo($search->user, NewHomesAlert::class, fn (NewHomesAlert $n) => $n->frequency === 'daily' && $n->deliveryIds === $ids);
        $this->assertSame(0, AlertDelivery::query()->whereNull('sent_at')->count());
        $this->assertSame('skipped', AlertDelivery::query()->where('listing_id', $gone->id)->value('channel'));

        // Nothing new: no email the next day.
        $this->artisan('soldly:alerts:digest', ['frequency' => 'daily'])->assertSuccessful();
        Notification::assertSentToTimes($search->user, NewHomesAlert::class, 1);
    }

    public function test_alert_emails_say_why_and_carry_working_unsubscribe_links(): void
    {
        $search = $this->search(['max_price' => 1_200_000]);
        $listing = $this->listing();
        $this->dispatch();
        $delivery = AlertDelivery::query()->firstOrFail();

        $mail = (new NewHomesAlert($search, [$delivery->id], 'instant'))->toMail($search->user);
        $text = implode("\n", $mail->introLines).implode("\n", $mail->outroLines);
        $this->assertStringContainsString('Why it matches: In Seaview, Within your budget', $text);
        $this->assertStringContainsString('/alerts/go/'.$delivery->token, $text);
        $this->assertStringContainsString("/buyer-alerts/{$search->token}/stop", $text);
        $this->assertStringContainsString("/buyer-alerts/{$search->token}?all=1", $text);
        $this->assertStringContainsString('You get this email because you saved the search', $text);
        $this->assertStringStartsWith('New home: 3 bed house in Seaview', $mail->subject);

        $email = new Email;
        foreach ($mail->callbacks as $callback) {
            $callback($email);
        }
        $this->assertStringContainsString("/buyer-alerts/{$search->token}/unsubscribe", (string) $email->getHeaders()->get('List-Unsubscribe')?->getBodyAsString());
        $this->assertSame('List-Unsubscribe=One-Click', $email->getHeaders()->get('List-Unsubscribe-Post')?->getBodyAsString());

        $push = (new NewHomesAlert($search, [$delivery->id], 'instant'))->toWebPush($search->user);
        $this->assertSame($delivery->url(), $push['url']);
        $this->assertStringContainsString('In Seaview', $push['body']);
        $this->assertSame($listing->id, $delivery->listing_id);
    }

    public function test_clicking_an_alert_counts_and_opens_the_home(): void
    {
        $search = $this->search(['last_opened_at' => null, 'keep_asked_at' => now()->subDay()]);
        $this->listing();
        $this->dispatch();
        $delivery = AlertDelivery::query()->firstOrFail();

        $this->get('/alerts/go/'.$delivery->token)->assertRedirectContains('/property/seaview-vic-3999-');
        $this->assertNotNull($delivery->fresh()?->clicked_at);
        $this->assertNotNull($search->fresh()?->last_opened_at);
        $this->assertNull($search->fresh()?->keep_asked_at);
        $this->get('/alerts/go/'.str_repeat('x', 32))->assertNotFound();
    }

    // The links in every email

    public function test_the_manage_page_changes_how_often_and_stops(): void
    {
        $search = $this->search();
        $base = 'http://homes.soldly.test/buyer-alerts/'.$search->token;

        $this->get($base)->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/buyer-alert-manage')->where('frequency', 'instant')->where('live', true));
        $this->post($base.'/frequency', ['frequency' => 'weekly'])->assertSessionHas('status');
        $this->assertSame('weekly', $search->fresh()?->frequency);
        $this->post($base.'/frequency', ['frequency' => 'hourly'])->assertSessionHasErrors('frequency');

        $this->post($base.'/stop-all')->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'all_stopped'));
        $this->assertNotNull(BuyerProfile::query()->where('user_id', $search->user_id)->value('emails_stopped_at'));
        $this->assertNotNull($search->fresh()?->stopped_at);
    }

    public function test_one_click_unsubscribe_needs_no_page_or_token_from_a_form(): void
    {
        $search = $this->search();

        $this->post('http://homes.soldly.test/buyer-alerts/'.$search->token.'/unsubscribe', ['List-Unsubscribe' => 'One-Click'])->assertOk();
        $this->assertNotNull($search->fresh()?->stopped_at);
    }

    public function test_searches_nobody_opens_for_a_year_ask_then_stop(): void
    {
        $old = $this->search(['confirmed_at' => now()->subMonths(13)]);
        $fresh = $this->search(['confirmed_at' => now()->subMonths(13), 'last_opened_at' => now()->subMonth()]);

        $this->artisan('soldly:alerts:hygiene')->assertSuccessful();
        Notification::assertSentTo($old->user, KeepSearchPrompt::class);
        Notification::assertNotSentTo($fresh->user, KeepSearchPrompt::class);
        $this->assertNotNull($old->fresh()?->keep_asked_at);

        Carbon::setTestNow(now()->addDays(31));
        $kept = $this->search(['confirmed_at' => now()->subMonths(14), 'keep_asked_at' => now()->subDays(31)]);
        $this->get('http://homes.soldly.test/buyer-alerts/'.$kept->token.'/keep')->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'kept'));

        $this->artisan('soldly:alerts:hygiene')->assertSuccessful();
        $this->assertNotNull($old->fresh()?->stopped_at);
        $this->assertNull($kept->fresh()?->stopped_at);
        $this->assertNull($fresh->fresh()?->stopped_at);
    }

    // Saved homes

    public function test_saved_homes_hear_about_price_inspections_and_status(): void
    {
        $user = User::factory()->create();
        $quiet = User::factory()->create();
        $listing = $this->listing();
        $this->dispatch();

        $this->actingAs($user)->post('/saved-homes', ['listing' => $listing->public_id])->assertSessionHas('status');
        $this->actingAs($quiet)->post('/saved-homes', ['listing' => $listing->public_id]);
        SavedHome::query()->where('user_id', $quiet->id)->update(['notify' => false]);

        $listing->forceFill(['price_min' => 950_000, 'price_max' => 1_000_000, 'price_display' => '$950,000 - $1,000,000'])->save();
        $this->dispatch();
        Notification::assertSentTo($user, SavedHomeChanged::class, fn (SavedHomeChanged $n) => str_starts_with((string) $n->delivery->summary, 'The price is now'));

        Inspection::query()->create(['listing_id' => $listing->id, 'type' => 'open_home', 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addMinutes(30)]);
        $listing->forceFill(['status' => ListingStatus::UnderOffer])->save();
        $this->dispatch();

        Notification::assertSentTo($user, SavedHomeChanged::class, fn (SavedHomeChanged $n) => $n->delivery->summary === 'A new inspection time was added');
        Notification::assertSentTo($user, SavedHomeChanged::class, fn (SavedHomeChanged $n) => $n->delivery->summary === 'It is now under offer');
        Notification::assertSentToTimes($user, SavedHomeChanged::class, 3);
        Notification::assertNotSentTo($quiet, SavedHomeChanged::class);
        $this->assertSame('It is now under offer', SavedHome::query()->where('user_id', $quiet->id)->value('last_change'));

        // An edit that doesn't touch the price sends nothing.
        $listing->forceFill(['headline' => 'New words'])->save();
        $this->dispatch();
        Notification::assertSentToTimes($user, SavedHomeChanged::class, 3);

        $this->actingAs($user)->get('/buyer/saved')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/buyer/saved')->has('homes', 1)
            ->where('homes.0.change', 'It is now under offer'));
    }

    public function test_the_heart_toggles_and_guests_sign_in_first(): void
    {
        $user = User::factory()->create();
        $listing = $this->listing();
        $page = 'http://homes.soldly.test/property/seaview-vic-3999-'.Str::lower($listing->public_id);

        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('saved', null));
        $this->get('/saved-homes/'.$listing->public_id.'/save')->assertRedirect('/login');

        $this->actingAs($user)->get('/saved-homes/'.$listing->public_id.'/save')->assertRedirectContains('/property/seaview-vic-3999-');
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('saved', true));
        $this->post('/saved-homes', ['listing' => $listing->public_id]);
        $this->assertSame(0, SavedHome::query()->count());
        $this->post('/saved-homes', ['listing' => str_repeat('z', 26)])->assertNotFound();
    }

    // Searches in the account

    public function test_a_buyer_saves_edits_stops_and_deletes_searches_in_their_account(): void
    {
        $user = User::factory()->create();
        $payload = [
            'name' => 'Beach house', 'suburb_ids' => [$this->seaview->id], 'radius_km' => 10, 'property_types' => ['house'],
            'min_price' => 800000, 'max_price' => 1200000, 'min_bedrooms' => 3, 'min_bathrooms' => 2, 'min_car_spaces' => 1, 'min_land_m2' => 400,
            'features' => ['swimming_pool'], 'keywords' => 'beach', 'sale_methods' => [SaleMethod::PrivateTreaty->value], 'private_only' => true,
            'frequency' => 'daily', 'channels' => ['email', 'push'],
        ];
        $this->actingAs($user)->post('/buyer/alerts', $payload)->assertSessionHas('status');
        $search = BuyerSearch::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertTrue($search->isLive());
        $this->assertSame(['swimming_pool'], $search->features);
        $this->assertSame(['email', 'push'], $search->channelList());
        $this->assertSame('Beach house', $search->label());

        $this->put('/buyer/alerts/'.$search->id, [...$payload, 'max_price' => 700000])->assertSessionHasErrors('max_price');
        $this->put('/buyer/alerts/'.$search->id, [...$payload, 'name' => '', 'channels' => []])->assertSessionHasErrors('channels');
        $this->put('/buyer/alerts/'.$search->id, [...$payload, 'name' => ''])->assertSessionHas('status');
        $this->assertStringStartsWith('Houses in Seaview (+10 km), $800k to $1.2m, 3+ beds', $search->fresh()?->label() ?? '');

        $this->get('/buyer/alerts')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/buyer/alerts')->has('searches', 1)
            ->where('searches.0.form.frequency', 'daily')->where('push.key', null));

        $this->post('/buyer/alerts/'.$search->id.'/stop');
        $this->assertFalse($search->fresh()?->isLive());
        $this->post('/buyer/alerts/'.$search->id.'/restart');
        $this->assertTrue($search->fresh()?->isLive());

        $other = User::factory()->create();
        $this->actingAs($other)->delete('/buyer/alerts/'.$search->id)->assertNotFound();
        $this->actingAs($user)->delete('/buyer/alerts/'.$search->id);
        $this->assertSame(0, BuyerSearch::query()->count());
    }

    public function test_save_this_search_fills_the_alert_form(): void
    {
        $this->get('http://homes.soldly.test/buyer-alerts?suburb_name=Seaview&min=700000&max=1200000&beds=3&property_type=townhouse')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/buyer-alerts')
                ->where('initialSuburbs.0.id', $this->seaview->id)
                ->where('initial.property_types', ['townhouse'])
                ->where('initial.max_price', 1200000)
                ->where('initial.min_bedrooms', 3));
    }

    // Web push

    public function test_push_messages_match_the_rfc_8291_example(): void
    {
        $body = WebPush::encrypt(
            'When I grow up, I want to be a watermelon',
            WebPush::unb64('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'),
            WebPush::unb64('BTBZMqHH6r4Tts7J_aSIgg'),
            [WebPush::unb64('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'), WebPush::unb64('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8')],
            WebPush::unb64('DGv6ra1nlYgDCS1FRnbzlw'),
        );

        $this->assertSame('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN', WebPush::b64($body));
    }

    public function test_instant_alerts_are_pushed_to_the_buyers_devices(): void
    {
        $keys = WebPush::generateKeys();
        config(['buyers.push.public_key' => $keys['public'], 'buyers.push.private_key' => $keys['private']]);
        [$uaPrivate, $uaPublic] = WebPush::newKeyPair();
        $auth = random_bytes(16);

        $user = User::factory()->create();
        $this->actingAs($user)->post('/buyer/push-subscriptions', [
            'endpoint' => 'https://push.example.test/send/abc', 'keys' => ['p256dh' => WebPush::b64($uaPublic), 'auth' => WebPush::b64($auth)],
        ])->assertSessionHas('status');
        $this->post('/buyer/push-subscriptions', ['endpoint' => 'https://push.example.test/send/bad', 'keys' => ['p256dh' => 'short', 'auth' => 'x']])->assertSessionHasErrors('endpoint');
        PushSubscription::query()->create(['user_id' => $user->id, 'endpoint' => 'https://push.example.test/send/gone', 'endpoint_hash' => hash('sha256', 'gone'),
            'p256dh' => WebPush::b64($uaPublic), 'auth' => WebPush::b64($auth)]);

        Http::fake(['push.example.test/send/abc' => Http::response('', 201), 'push.example.test/send/gone' => Http::response('', 410)]);
        $search = $this->search(['channels' => ['email', 'push']], [], $user);
        $this->listing();
        $this->dispatch();

        $delivery = AlertDelivery::query()->firstOrFail();
        $notification = new NewHomesAlert($search, [$delivery->id], 'instant');
        $this->assertContains(WebPushChannel::class, $notification->via($user));
        app(WebPushChannel::class)->send($user, $notification);

        Http::assertSent(function (ClientRequest $request) use ($uaPrivate, $uaPublic, $auth, $keys, $delivery) {
            if ($request->url() !== 'https://push.example.test/send/abc') {
                return false;
            }
            $message = json_decode(WebPush::decrypt($request->body(), $uaPrivate, $uaPublic, $auth), true);
            [$jwt, $k] = explode(', k=', substr($request->header('Authorization')[0], strlen('vapid t=')));
            [$h, $c, $sig] = explode('.', $jwt);
            $claims = json_decode(WebPush::unb64($c), true);

            return $request->header('Content-Encoding')[0] === 'aes128gcm'
                && $message['url'] === $delivery->url()
                && $k === $keys['public']
                && $claims['aud'] === 'https://push.example.test'
                && openssl_verify($h.'.'.$c, WebPush::rawToDer(WebPush::unb64($sig)), WebPush::publicPem(WebPush::unb64($keys['public'])), OPENSSL_ALGO_SHA256) === 1;
        });
        $this->assertNotNull($delivery->fresh()?->pushed_at);
        $this->assertSame(1, PushSubscription::query()->count(), 'a subscription the push service says is gone is deleted');

        $this->delete('/buyer/push-subscriptions');
        $this->assertSame(0, PushSubscription::query()->count());
    }
}
