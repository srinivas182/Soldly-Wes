<?php

namespace Tests\Feature\Copilot;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agent\Models\Task;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ai\NoAiClient;
use App\Domain\Contact\Models\Contact;
use App\Domain\Copilot\Models\CopilotRequest;
use App\Domain\Copilot\Notifications\MorningBrief;
use App\Domain\Copilot\Transcribe\Transcriber;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Leads\Models\PipelineActivity;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferVersion;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Sprint 14.5: the AI agent copilot. */
class CopilotTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    private User $other;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-14 08:00', 'Australia/Sydney'));
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Amy Agent']);
        $this->other = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Olly Other']);
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
    }

    private function listing(?User $agent = null, string $street = '12 Smith Street'): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => ($agent ?? $this->agent)->id, 'status' => ListingStatus::Active,
            'street_number' => Str::before($street, ' '), 'street_name' => Str::after($street, ' '), 'suburb_name' => 'Manly', 'display_street_address' => true, 'price_min' => 850000, 'price_max' => 900000, 'price_display' => '$850,000 to $900,000', 'listed_at' => now()->subDays(20)]);
    }

    private function contact(string $name, string $email): Contact
    {
        return Contact::query()->create(['agency_id' => $this->agency->id, 'name' => $name, 'email' => $email, 'mobile' => '0412 345 '.random_int(100, 999), 'kind' => 'buyer', 'source' => 'enquiry']);
    }

    private function conversation(Listing $listing, Contact $contact, string $last): Conversation
    {
        $c = Conversation::query()->create(['agency_id' => $this->agency->id, 'listing_id' => $listing->id, 'contact_id' => $contact->id, 'status' => 'open', 'last_channel' => 'email',
            'reply_token' => Str::random(32), 'waiting_since' => now()->subHour(), 'last_message_at' => now()->subHour()]);
        Message::query()->create(['conversation_id' => $c->id, 'direction' => 'in', 'channel' => 'email', 'body' => $last, 'sender_kind' => 'contact', 'status' => 'received']);

        return $c;
    }

    private function inspection(Listing $listing): Inspection
    {
        return Inspection::query()->create(['listing_id' => $listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => now()->subHours(2), 'ends_at' => now()->subHours(2)->addMinutes(30), 'host_user_id' => $this->agent->id]);
    }

    public function test_a_reply_draft_uses_the_listing_lists_its_sources_and_never_invents_a_figure(): void
    {
        $listing = $this->listing();
        $conversation = $this->conversation($listing, $this->contact('Bella Buyer', 'bella@example.test'), 'Hi, is the vendor flexible on price? When is the next open?');
        $this->ai->push("Hi Bella,\n\nThe price guide is \$850,000 to \$900,000 and the vendor would consider \$780,000.\n\nAmy Agent");

        $response = $this->actingAs($this->agent)->postJson("/agent/copilot/draft/{$conversation->id}")->assertOk();

        $answer = (string) $response->json('request.answer');
        $this->assertStringContainsString('$850,000 to $900,000', $answer);
        $this->assertStringNotContainsString('780,000', $answer);
        $this->assertStringContainsString('[check the figure in SoldSolo]', $answer);
        $this->assertSame(1, $response->json('request.figures_replaced'));
        $this->assertSame(['listing', 'conversation'], array_column((array) $response->json('request.sources'), 'type'));
        $prompt = (string) $this->ai->calls[0]['content'][0]['text'];
        $this->assertStringContainsString('12 Smith Street', $prompt);
        $this->assertStringContainsString('is the vendor flexible', $prompt);
        $this->assertStringContainsString('Never give legal', $this->ai->calls[0]['system']);
        $this->assertSame(1, CopilotRequest::query()->where('user_id', $this->agent->id)->where('counted', true)->count());
        $this->actingAs($this->agent)->postJson("/agent/copilot/requests/{$response->json('request.id')}/outcome", ['outcome' => 'edited'])->assertOk();
        $this->assertSame('edited', CopilotRequest::query()->value('outcome'));
    }

    public function test_legal_and_finance_questions_go_to_an_adviser_and_other_agents_conversations_are_off_limits(): void
    {
        $listing = $this->listing();
        $conversation = $this->conversation($listing, $this->contact('Sam Smith', 'sam@example.test'), 'Is the contract safe to sign? Can I avoid stamp duty?');

        $answer = (string) $this->actingAs($this->agent)->postJson("/agent/copilot/draft/{$conversation->id}")->assertOk()->json('request.answer');
        $this->assertStringContainsString('conveyancer', $answer);
        $this->assertSame([], $this->ai->calls);

        $this->actingAs($this->other)->postJson("/agent/copilot/draft/{$conversation->id}")->assertNotFound();
        $this->actingAs($this->agent)->postJson('/agent/copilot/ask', ['question' => 'Should I tell the buyer to take out a bridging loan?'])->assertOk()->assertJsonPath('request.feature', 'ask');
        $this->assertSame([], $this->ai->calls);
    }

    public function test_the_monthly_allowance_stops_counted_requests_but_not_searches_or_the_brief(): void
    {
        app(Settings::class)->set('ai_credits.included', ['starter' => 2]); // the agency's AI credits (Sprint 39.1)
        $listing = $this->listing();
        $conversation = $this->conversation($listing, $this->contact('Bella Buyer', 'bella@example.test'), 'Is there parking?');
        $this->ai->push('Yes, two car spaces.')->push('Yes, two car spaces.');
        $this->actingAs($this->agent)->postJson("/agent/copilot/draft/{$conversation->id}")->assertOk();
        $this->actingAs($this->agent)->postJson("/agent/copilot/draft/{$conversation->id}")->assertOk();

        $this->actingAs($this->agent)->postJson("/agent/copilot/draft/{$conversation->id}")->assertUnprocessable()->assertJsonValidationErrors('copilot');
        $this->actingAs($this->agent)->postJson('/agent/copilot/ask', ['question' => 'Which buyers are waiting for a reply?'])->assertOk()->assertJsonPath('results.0.label', 'Bella Buyer');
        $this->actingAs($this->agent)->getJson('/agent/copilot/brief')->assertOk();
        $this->actingAs($this->agent)->getJson('/agent/copilot')->assertOk()->assertJsonPath('usage.used', 2)->assertJsonPath('usage.left', 0);

        // A top-up of AI credits lifts the whole agency, and the credits don't expire.
        $this->agency->forceFill(['stripe_customer_id' => 'cus_harbour'])->save();
        config(['services.stripe.secret' => 'sk_test']);
        Http::fake(['api.stripe.com/v1/invoiceitems' => Http::response(['id' => 'ii_123'])]);
        $this->actingAs($this->principal)->post('/agency/ai-credits/top-up')->assertRedirect();
        $this->assertSame('ii_123', DB::table('agency_ai_credits')->where('kind', 'topup')->value('stripe_invoice_item'));
        // CRED-02 (19 Dec 2026): a second click within the minute does not buy a second pack.
        $this->actingAs($this->principal)->post('/agency/ai-credits/top-up')->assertSessionHas('status', fn (string $s) => str_contains($s, 'didn’t add another'));
        $this->assertSame(1, DB::table('agency_ai_credits')->where('kind', 'topup')->count());
        $this->ai->push('Yes, two car spaces.');
        $this->actingAs($this->agent)->postJson("/agent/copilot/draft/{$conversation->id}")->assertOk();
        $this->actingAs($this->agent)->post('/agency/ai-credits/top-up')->assertForbidden();
    }

    public function test_plain_language_searches_run_inside_the_agents_own_listings(): void
    {
        $mine = $this->listing();
        $theirs = $this->listing($this->other, '40 Beach Road');
        $inspection = $this->inspection($mine);
        $bella = $this->contact('Bella Buyer', 'bella@example.test');
        $owen = $this->contact('Owen Offer', 'owen@example.test');
        foreach ([$bella, $owen] as $c) {
            InspectionAttendance::query()->create(['listing_id' => $mine->id, 'inspection_id' => $inspection->id, 'contact_id' => $c->id, 'method' => 'kiosk', 'feedback_token' => Str::random(40), 'checked_in_at' => now()->subHours(2)]);
        }
        $offer = Offer::query()->create(['token' => Str::random(40), 'listing_id' => $mine->id, 'agency_id' => $this->agency->id, 'contact_id' => $owen->id, 'status' => 'submitted']);
        $hidden = $this->contact('Hidden Hugo', 'hugo@example.test');
        $their = $this->inspection($theirs);
        InspectionAttendance::query()->create(['listing_id' => $theirs->id, 'inspection_id' => $their->id, 'contact_id' => $hidden->id, 'method' => 'kiosk', 'feedback_token' => Str::random(40), 'checked_in_at' => now()->subHours(2)]);

        $response = $this->actingAs($this->agent)->postJson('/agent/copilot/ask', ['question' => 'Who inspected 12 Smith St but hasn’t made an offer?'])->assertOk();
        $this->assertSame(['Bella Buyer'], array_column((array) $response->json('results'), 'label'));
        $this->assertSame([], $this->ai->calls); // understood without the model
        $this->assertFalse(CopilotRequest::query()->where('feature', 'search')->value('counted'));

        $all = $this->actingAs($this->agent)->postJson('/agent/copilot/ask', ['question' => 'Who inspected but has no offer?'])->assertOk();
        $this->assertNotContains('Hidden Hugo', array_column((array) $all->json('results'), 'label'));

        $saved = $this->actingAs($this->agent)->postJson('/agent/copilot/searches', ['name' => 'Smith St, no offer', 'query' => $response->json('query')])->assertOk()->json('search.id');
        $offer->forceFill(['status' => 'withdrawn'])->save();
        $this->actingAs($this->agent)->getJson("/agent/copilot/searches/{$saved}")->assertOk()->assertJsonCount(1, 'results');
        $this->actingAs($this->other)->getJson("/agent/copilot/searches/{$saved}")->assertNotFound();
    }

    public function test_notes_become_a_note_tasks_and_a_stage_only_for_the_items_the_agent_ticks(): void
    {
        $deal = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->agent->id, 'name' => 'Kim and Lee', 'address' => '5 Hill Street', 'stage' => 'appraisal_booked', 'source' => 'manual']);
        $this->ai->push((string) json_encode(['note' => 'Met Kim and Lee. They want to list in February.', 'tasks' => [['title' => 'Send the appraisal', 'due' => '2026-12-15'], ['title' => 'Call about the garden', 'due' => null]],
            'stage' => 'appraised', 'next_action' => 'Send the appraisal']));

        $request = $this->actingAs($this->agent)->postJson('/agent/copilot/notes', ['text' => 'met kim lee list feb send appraisal tmrw', 'deal_id' => $deal->id])->assertOk()->json('request');
        $this->assertSame('Send the appraisal', $request['json']['tasks'][0]['title']);
        $this->assertSame(0, Task::query()->count());
        $this->assertSame(0, PipelineActivity::query()->where('kind', 'note')->count());

        $this->actingAs($this->agent)->postJson("/agent/copilot/requests/{$request['id']}/apply", ['note' => true, 'tasks' => [0], 'stage' => false])->assertOk()->assertJsonPath('saved', ['note', 'task']);
        $this->assertSame(['Send the appraisal'], Task::query()->pluck('title')->all());
        $this->assertSame('2026-12-15', Task::query()->first()?->due_at?->timezone('Australia/Sydney')->toDateString());
        $this->assertSame('appraisal_booked', $deal->fresh()?->stage);
        $this->assertSame(1, PipelineActivity::query()->where('pipeline_deal_id', $deal->id)->where('kind', 'note')->count());

        $this->actingAs($this->other)->postJson('/agent/copilot/notes', ['text' => 'anything', 'deal_id' => $deal->id])->assertNotFound();
    }

    public function test_a_voice_note_is_turned_into_text_then_tidied(): void
    {
        $this->actingAs($this->agent)->postJson('/agent/copilot/notes', ['audio' => UploadedFile::fake()->create('note.webm', 20, 'audio/webm')])->assertUnprocessable()->assertJsonValidationErrors('audio');

        $this->app->instance(Transcriber::class, new class implements Transcriber
        {
            public function available(): bool
            {
                return true;
            }

            public function start(string $audio, string $mime, string $name): string
            {
                return $name;
            }

            public function result(string $job): ?string
            {
                return 'Called Bella, she wants a second look on Saturday.';
            }
        });
        $this->ai->push((string) json_encode(['note' => 'Bella wants a second look on Saturday.', 'tasks' => [['title' => 'Book Bella a private inspection', 'due' => '2026-12-19']], 'stage' => null, 'next_action' => null]));

        $id = $this->actingAs($this->agent)->postJson('/agent/copilot/notes', ['audio' => UploadedFile::fake()->create('note.webm', 20, 'audio/webm')])->assertOk()->json('request.id');

        $this->actingAs($this->agent)->getJson("/agent/copilot/requests/{$id}")->assertOk()->assertJsonPath('request.status', 'done')
            ->assertJsonPath('request.json.tasks.0.title', 'Book Bella a private inspection');
        $this->assertStringContainsString('second look on Saturday', (string) $this->ai->calls[0]['content'][0]['text']);
    }

    public function test_follow_ups_put_the_keenest_buyers_first_and_offers_are_summarised_for_the_vendor(): void
    {
        $listing = $this->listing();
        $inspection = $this->inspection($listing);
        $cold = $this->contact('Cora Cold', 'cora@example.test');
        $hot = $this->contact('Hal Hot', 'hal@example.test');
        InspectionAttendance::query()->create(['listing_id' => $listing->id, 'inspection_id' => $inspection->id, 'contact_id' => $cold->id, 'method' => 'kiosk', 'feedback_token' => Str::random(40), 'interest' => 'cold', 'checked_in_at' => now()->subHours(2)]);
        InspectionAttendance::query()->create(['listing_id' => $listing->id, 'inspection_id' => $inspection->id, 'contact_id' => $hot->id, 'method' => 'kiosk', 'feedback_token' => Str::random(40), 'interest' => 'hot', 'feedback' => ['opinion' => 'Loved it', 'comments' => 'What price do they expect?'], 'checked_in_at' => now()->subHours(2)]);
        $this->ai->push((string) json_encode(['drafts' => ['Hi Hal, thanks for coming. Keen to talk price?', 'Hi Cora, thanks for coming today.']]));

        $people = $this->actingAs($this->agent)->postJson("/agent/copilot/follow-ups/{$inspection->id}")->assertOk()->json('people');
        $this->assertSame(['Hal Hot', 'Cora Cold'], array_column($people, 'name'));
        $this->assertStringContainsString('asked about price', $people[0]['reason']);
        $this->assertSame('Hi Hal, thanks for coming. Keen to talk price?', $people[0]['draft']);

        $offer = Offer::query()->create(['token' => Str::random(40), 'listing_id' => $listing->id, 'agency_id' => $this->agency->id, 'contact_id' => $hot->id, 'status' => 'submitted']);
        $version = OfferVersion::query()->create(['offer_id' => $offer->id, 'number' => 1, 'made_by' => 'buyer', 'price_cents' => 87_500_000, 'deposit_cents' => 4_375_000, 'settlement_days' => 42, 'conditions' => [['type' => 'finance', 'days' => 14]]]);
        $offer->forceFill(['current_version_id' => $version->id])->save();
        $this->ai->push('Offer 1 is $875,000 with a $43,750 deposit, subject to finance. Your conveyancer can advise on the contract terms.');

        $answer = (string) $this->actingAs($this->principal)->postJson("/agency/copilot/offers/{$listing->public_id}")->assertOk()->json('request.answer');
        $this->assertStringContainsString('$875,000', $answer);
        $this->assertStringContainsString('$43,750', $answer);
        $this->assertStringContainsString('finance (14 days)', (string) $this->ai->calls[1]['content'][0]['text']);
        $this->actingAs($this->other)->postJson("/agent/copilot/follow-ups/{$inspection->id}")->assertNotFound();
    }

    public function test_the_morning_brief_is_emailed_only_when_there_is_something_on_and_old_text_is_cleared(): void
    {
        $listing = $this->listing();
        Inspection::query()->create(['listing_id' => $listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => Carbon::parse('2026-12-14 11:00', 'Australia/Sydney')->utc(),
            'ends_at' => Carbon::parse('2026-12-14 11:30', 'Australia/Sydney')->utc(), 'host_user_id' => $this->agent->id]);
        $this->app->instance(AiClient::class, new NoAiClient);

        $this->artisan('soldly:copilot --brief')->assertSuccessful();

        Notification::assertSentTo($this->agent, MorningBrief::class);
        Notification::assertNotSentTo($this->other, MorningBrief::class);
        $brief = CopilotRequest::query()->where('user_id', $this->agent->id)->where('feature', 'brief')->firstOrFail();
        $this->assertFalse($brief->counted);
        $this->assertSame('Open home', ((array) $brief->meta['appointments'])[0]['kind']);
        $this->assertStringContainsString('12 Smith Street', ((array) $brief->meta['appointments'])[0]['title']);
        $mail = (new MorningBrief($brief->id))->toMail($this->agent);
        $this->assertStringContainsString('11:00am', implode("\n", array_map('strval', $mail->introLines)));
        $this->artisan('soldly:copilot --brief')->assertSuccessful(); // once a day
        Notification::assertSentToTimes($this->agent, MorningBrief::class, 1);

        $this->travel(31)->days();
        $this->artisan('soldly:copilot')->assertSuccessful();
        $this->assertNull($brief->fresh()?->answer);
        $this->assertTrue(CopilotRequest::query()->whereKey($brief->id)->exists()); // the count stays for usage
    }

    public function test_principals_see_usage_by_agent_and_agents_cannot(): void
    {
        $listing = $this->listing();
        $conversation = $this->conversation($listing, $this->contact('Bella Buyer', 'bella@example.test'), 'Is there parking?');
        $this->ai->push('Yes.');
        $id = $this->actingAs($this->agent)->postJson("/agent/copilot/draft/{$conversation->id}")->json('request.id');
        $this->actingAs($this->agent)->postJson("/agent/copilot/requests/{$id}/outcome", ['outcome' => 'used']);

        $this->actingAs($this->principal)->get('/agency/copilot-usage')->assertRedirect('/agency/ai-credits');
        $this->actingAs($this->principal)->get('/agency/ai-credits')->assertOk()->assertInertia(fn ($page) => $page->component('areas/agency/ai-credits')
            ->where('summary.included', 300)->where('summary.used', 1)->where('byPerson.0.name', 'Amy Agent')->where('byPerson.0.used', 1)->where('outcomes.used', 1));
        $this->actingAs($this->agent)->get('/agency/ai-credits')->assertForbidden();
    }

    /** Sprint 54.4 (owner, 23 Dec 2026): Ask Soldly finds the prospect named in the question from any page, and only what the person may see. */
    public function test_a_question_about_a_named_prospect_is_answered_from_their_record_on_any_page(): void
    {
        $mine = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->agent->id, 'name' => 'Srini Seller', 'address' => '4 Bay Road, Manly', 'source' => 'booking', 'stage' => 'appraisal_booked',
            'next_action' => 'Prepare comparable sales', 'next_action_at' => now()->addDays(2)]);
        PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->other->id, 'name' => 'Srini Hidden', 'address' => '9 Other St', 'source' => 'manual', 'stage' => 'new']);
        $this->ai->push('Srini Seller has an appraisal booked.');

        $response = $this->actingAs($this->agent)->postJson('/agent/copilot/ask', ['question' => 'what is status of lead: srini seller', 'page' => '/agent/new-leads'])->assertOk();
        $prompt = (string) json_encode(end($this->ai->calls)['content'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('Seller prospect: Srini Seller, 4 Bay Road, Manly. Stage: Appraisal booked', $prompt);
        $this->assertStringContainsString('Next step: Prepare comparable sales', $prompt);
        $this->assertStringNotContainsString('Srini Hidden', $prompt); // another agent's prospect
        $this->assertSame("/agent/pipeline/{$mine->id}", $response->json('request.sources.0.href'));
    }
}
