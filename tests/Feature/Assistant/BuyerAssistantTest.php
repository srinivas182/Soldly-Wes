<?php

namespace Tests\Feature\Assistant;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Assistant\BuyerAssistant;
use App\Domain\Demo\DemoAiClient;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Inbox\Notifications\BuyerMessageReceived;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\Models\SuburbMedian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BuyerAssistantTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09 21:30', 'Australia/Sydney'));
        config(['inertia.ssr.enabled' => false, 'inbox.inbound_domain' => 'in.soldly.test', 'soldly.domains.house' => 'homes.soldly.test']);
        Notification::fake();
        Mail::fake();
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Kate Seller']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(3),
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'car_spaces' => 2]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function page(): string
    {
        return 'http://homes.soldly.test'.app(PublicListings::class)->path($this->listing);
    }

    /** @param array<string, mixed> $reply */
    private function aiSays(array $reply): void
    {
        $this->ai->push((string) json_encode($reply + ['sources' => [], 'handover' => false, 'reason' => null, 'book_inspection_id' => null]));
    }

    private function ask(string $message): TestResponse
    {
        return $this->postJson($this->page().'/assistant', ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'message' => $message]);
    }

    private function conversation(): Conversation
    {
        return Conversation::query()->where('listing_id', $this->listing->id)->firstOrFail();
    }

    public function test_the_assistant_answers_from_the_listing_details_and_says_it_is_an_ai(): void
    {
        $this->get($this->page())->assertInertia(fn (AssertableInertia $p) => $p->where('listing.assistant', true));
        $this->aiSays(['answer' => 'Yes, there are two car spaces.', 'sources' => ['parking']]);

        $response = $this->ask('Is there off-street parking?')->assertOk();
        $messages = $response->json('messages');
        $this->assertCount(2, $messages);
        $this->assertSame('You', $messages[0]['from']);
        $this->assertSame('AI assistant', $messages[1]['from']);
        $this->assertStringStartsWith("Hi, I'm the AI assistant for this listing.", $messages[1]['body']);
        $this->assertStringContainsString('two car spaces', $messages[1]['body']);
        $this->assertStringContainsString('Manly', $this->ai->calls[0]['content'][0]['text']);
        $this->assertStringContainsString('Use only the LISTING DETAILS', $this->ai->calls[0]['system']);
        Notification::assertNothingSent(); // answered: the seller is not woken at 9:30pm

        // The second answer does not repeat the introduction, and the buyer can read the chat back.
        $this->aiSays(['answer' => 'It has three bedrooms.', 'sources' => ['bedrooms']]);
        $token = (string) $response->json('token');
        $this->postJson($this->page()."/assistant/{$token}", ['message' => 'How many bedrooms?'])->assertOk();
        $this->assertSame('It has three bedrooms.', $this->getJson($this->page()."/assistant/{$token}")->json('messages.3.body'));

        // The seller sees it in their inbox with a banner.
        $conversation = $this->conversation();
        $this->actingAs($this->seller)->get("/seller/inbox/{$conversation->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('current.assistant.state', 'active')->where('current.channel', 'chat')->where('assistant.listings.0.enabled', true));
    }

    public function test_price_offers_legal_and_finance_go_straight_to_the_seller(): void
    {
        foreach (['Would they accept an offer of $1.2m?', 'Can my solicitor see the section 32?', 'Do you know a mortgage broker?', 'Can I speak to a real person?'] as $i => $question) {
            $this->postJson('http://homes.soldly.test'.app(PublicListings::class)->path($this->listing).'/assistant', ['name' => 'Buyer '.$i, 'email' => "b{$i}@buyer.test", 'message' => $question])
                ->assertOk()->assertJsonPath('messages.1.from', 'AI assistant');
        }

        $this->assertSame([], $this->ai->calls);
        $conversations = Conversation::query()->where('listing_id', $this->listing->id)->orderBy('id')->get();
        $this->assertSame(['handed_over'], $conversations->pluck('assistant_state')->unique()->values()->all());
        $this->assertSame('Handed to you because the buyer asked about price or an offer.', $conversations[0]->assistant_note);
        $this->assertSame('Handed to you because the buyer asked a legal question.', $conversations[1]->assistant_note);
        $this->assertStringContainsString("I've passed it to the seller", (string) $conversations[0]->messages()->where('sender_kind', 'ai')->value('body'));
        Notification::assertSentTo($this->seller, BuyerMessageReceived::class);

        // Once handed over, the assistant stays quiet in that conversation.
        $this->postJson($this->page().'/assistant/'.$conversations[0]->reply_token, ['message' => 'What about the parking?'])->assertOk();
        $this->assertSame([], $this->ai->calls);
    }

    public function test_answers_without_sources_or_that_fail_the_wording_checks_go_to_a_person(): void
    {
        $this->aiSays(['answer' => 'It is close to the best school in the area.']);
        $this->ask('Which school zone is it in?')->assertOk();
        $this->assertSame('handed_over', $this->conversation()->assistant_state);
        $this->assertStringContainsString('not in the listing details', (string) $this->conversation()->assistant_note);

        $this->conversation()->delete();
        $this->aiSays(['answer' => 'Call Kate on 0412 345 678.', 'sources' => ['description']]);
        $this->ask('Is the kitchen new?')->assertOk();
        $this->assertSame('Handed to you because the answer needed a person to check it.', $this->conversation()->assistant_note);
        $this->assertSame(0, Message::query()->where('body', 'like', '%0412%')->count());
    }

    public function test_a_partly_answered_message_still_goes_to_the_seller(): void
    {
        $this->aiSays(['answer' => 'There are two car spaces.', 'sources' => ['car spaces'], 'unanswered' => ['How old is the roof?']]);

        $this->ask('How many car spaces, and how old is the roof?')->assertOk();

        $conversation = $this->conversation();
        $this->assertSame('handed_over', $conversation->assistant_state);
        $this->assertSame('open', $conversation->status); // "Needs a reply", not "Waiting on the buyer"
        $this->assertSame('The assistant answered part of this. Still to answer: How old is the roof?.', $conversation->assistant_note);
        $body = (string) $conversation->messages()->where('sender_kind', 'ai')->value('body');
        $this->assertStringContainsString('two car spaces', $body);
        $this->assertStringContainsString("I've passed your other question to the seller", $body);
        $this->assertStringContainsString('"unanswered"', $this->ai->calls[0]['system']);
        Notification::assertSentTo($this->seller, BuyerMessageReceived::class);
    }

    public function test_the_demo_assistant_answers_part_and_passes_on_the_rest(): void
    {
        $text = "LISTING DETAILS:\n".json_encode(['features' => ['Solar panels', 'Deck']])."\nINSPECTION TIMES:\n".json_encode([['id' => 1, 'when' => 'Sat 19 Dec, 10:00-10:30am']])
            ."\nCONVERSATION SO FAR:\n\nLATEST BUYER MESSAGE:\nHi Olivia, is the solar system owned outright, and how old is the roof? We'd like to come to the open home.";
        $reply = app(DemoAiClient::class)->complete('demo', 'Reply with "book_inspection_id"', [['type' => 'text', 'text' => $text]], 600)->json();

        $this->assertFalse($reply['handover']);
        $this->assertStringContainsString('Sat 19 Dec', $reply['answer']);
        $this->assertSame(['Is the solar system owned outright?', 'How old is the roof?'], $reply['unanswered']);
    }

    public function test_the_assistant_books_an_open_home_time(): void
    {
        $inspection = Inspection::query()->create(['listing_id' => $this->listing->id, 'type' => 'open_home', 'starts_at' => Carbon::parse('2026-12-12 11:00', 'Australia/Sydney')->utc(), 'ends_at' => Carbon::parse('2026-12-12 11:30', 'Australia/Sydney')->utc()]);
        $this->aiSays(['answer' => 'Sure, I can book you in.', 'book_inspection_id' => $inspection->id]);

        $body = (string) $this->ask('Can I come to the Saturday open home?')->assertOk()->json('messages.1.body');

        $this->assertStringContainsString("You're booked for Sat 12 Dec, 11:00–11:30am", $body);
        $booking = InspectionBooking::query()->firstOrFail();
        $this->assertSame($inspection->id, $booking->inspection_id);
        $this->assertSame('assistant', $booking->source);
        $this->assertStringContainsString('"id":'.$inspection->id, $this->ai->calls[0]['content'][0]['text']);
    }

    public function test_the_assistant_stops_when_the_seller_replies_or_takes_over(): void
    {
        $this->aiSays(['answer' => 'Yes, two car spaces.', 'sources' => ['parking']]);
        $token = (string) $this->ask('Parking?')->json('token');
        $conversation = $this->conversation();

        $this->actingAs($this->seller)->post("/seller/inbox/{$conversation->id}/reply", ['body' => 'Hi Bea, happy to show you through.'])->assertSessionHasNoErrors();
        $this->assertSame('Seller', $this->getJson($this->page()."/assistant/{$token}")->json('messages.2.from'));

        $this->postJson($this->page()."/assistant/{$token}", ['message' => 'Great, is Saturday ok?'])->assertOk();
        $this->assertCount(1, $this->ai->calls);
        Notification::assertSentTo($this->seller, BuyerMessageReceived::class);

        // Take over before replying.
        $other = $this->postJson($this->page().'/assistant', ['name' => 'Cal', 'email' => 'cal@buyer.test', 'message' => 'Parking?'])->json('token');
        $second = Conversation::query()->where('reply_token', $other)->firstOrFail();
        $this->assertCount(2, $this->ai->calls);
        $this->actingAs($this->seller)->post("/seller/inbox/{$second->id}/take-over")->assertSessionHas('status');
        $this->assertSame('off', $second->fresh()?->assistant_state);
        $this->postJson($this->page()."/assistant/{$other}", ['message' => 'And the strata fees?'])->assertOk();
        $this->assertCount(2, $this->ai->calls);
    }

    public function test_daily_limits_hand_the_conversation_over(): void
    {
        config(['ai.assistant.per_conversation_daily' => 1]);
        $this->aiSays(['answer' => 'Two car spaces.', 'sources' => ['parking']]);
        $token = (string) $this->ask('Parking?')->json('token');
        $this->postJson($this->page()."/assistant/{$token}", ['message' => 'And bedrooms?'])->assertOk();

        $this->assertCount(1, $this->ai->calls);
        $this->assertSame('Handed to you because the assistant reached its daily limit.', $this->conversation()->assistant_note);
    }

    public function test_an_emailed_enquiry_gets_an_answer_and_agencies_are_off_until_they_switch_it_on(): void
    {
        $this->aiSays(['answer' => 'Yes, there are two car spaces.', 'sources' => ['parking']]);
        $this->post($this->page().'/enquiries', ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'message' => 'Is there parking?'])->assertSessionHasNoErrors();
        $this->artisan('soldly:outbox:dispatch')->assertSuccessful();

        $reply = Message::query()->where('sender_kind', 'ai')->firstOrFail();
        $this->assertSame('email', $reply->channel);
        $this->assertStringContainsString('two car spaces', $reply->body);

        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $agencyListing = Listing::factory()->create(['agency_id' => $agency->id, 'lead_agent_id' => $agent->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDay()]);
        $this->assertFalse(BuyerAssistant::enabledFor($agencyListing));

        // Only principals set the agency default; agents can switch their own listings.
        $this->actingAs($agent)->put('/agent/assistant', ['listing' => null, 'enabled' => true])->assertForbidden();
        $this->actingAs($principal)->put('/agency/assistant', ['listing' => null, 'enabled' => true])->assertSessionHas('status');
        $this->assertTrue(BuyerAssistant::enabledFor($agencyListing->fresh()));
        $this->actingAs($agent)->put('/agent/assistant', ['listing' => $agencyListing->public_id, 'enabled' => false])->assertSessionHas('status');
        $this->assertFalse(BuyerAssistant::enabledFor($agencyListing->fresh()));
    }

    public function test_sellers_can_switch_it_off_and_buyers_can_delete_their_chat(): void
    {
        $other = Listing::factory()->create(['seller_id' => User::factory()->create()->id, 'agency_id' => null, 'status' => ListingStatus::Active]);
        $this->actingAs($this->seller)->put('/seller/assistant', ['listing' => $other->public_id, 'enabled' => false])->assertNotFound();
        $this->actingAs($this->seller)->put('/seller/assistant', ['listing' => null, 'enabled' => false])->assertForbidden();
        $this->actingAs($this->seller)->put('/seller/assistant', ['listing' => $this->listing->public_id, 'enabled' => false])->assertSessionHas('status');
        auth()->logout();

        $token = (string) $this->ask('Parking?')->assertOk()->json('token');
        $this->assertSame([], $this->ai->calls);
        $this->assertCount(1, $this->getJson($this->page()."/assistant/{$token}")->json('messages'));
        Notification::assertSentTo($this->seller, BuyerMessageReceived::class);

        $this->deleteJson($this->page()."/assistant/{$token}")->assertOk();
        $this->assertSame(0, Conversation::query()->count());
        $this->getJson($this->page()."/assistant/{$token}")->assertNotFound();
    }

    public function test_it_uses_suburb_data_and_points_buyers_to_a_private_inspection_request(): void
    {
        $suburb = Suburb::factory()->create(['name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095']);
        $this->listing->forceFill(['suburb_id' => $suburb->id])->saveQuietly();
        SuburbMedian::query()->create(['suburb_id' => $suburb->id, 'property_type' => 'house', 'median_price' => 3150000, 'period_end' => now()->subMonths(2)->endOfMonth()->toDateString(), 'source' => 'NSW Valuer General']);
        $this->ai->push((string) json_encode(['answer' => 'Happy to arrange another time.', 'sources' => [], 'handover' => false, 'reason' => null, 'book_inspection_id' => null, 'private_inspection' => true]));

        $body = (string) $this->ask('Can I see it on Tuesday evening?')->assertOk()->json('messages.1.body');

        $this->assertStringContainsString('Median sale price for houses in Manly: $3,150,000', $this->ai->calls[0]['content'][0]['text']);
        $this->assertStringContainsString('NSW Valuer General', $this->ai->calls[0]['content'][0]['text']);
        $this->assertStringContainsString('choose "Ask for a private inspection" on the listing page: http://homes.soldly.test/property/', $body);
        $this->assertSame('active', $this->conversation()->assistant_state);
    }
}
