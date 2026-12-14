<?php

namespace Tests\Feature\Ai;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\Bot\AskSoldly;
use App\Domain\Ai\Bot\DemoCalendar;
use App\Domain\Ai\Bot\Models\BotConversation;
use App\Domain\Ai\Bot\Models\DemoBooking;
use App\Domain\Ai\Bot\Notifications\DemoBooked;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 39.2: Ask Soldly on the main site answers from real facts and books demos in Soldly's calendar. */
class AskSoldlyTest extends TestCase
{
    use RefreshDatabase;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.contact.enquiries_email' => 'hello@soldly.test']);
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed([AgencyPlanSeeder::class, StorefrontSeeder::class, SellerPackageSeeder::class]);
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
        Carbon::setTestNow(Carbon::parse('2027-06-07 08:00', 'Australia/Sydney')); // a Monday
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function start(): string
    {
        return (string) $this->postJson('/ask/start')->assertOk()->assertJsonPath('name', 'Ask SoldSolo')->json('id');
    }

    public function test_it_answers_from_the_real_prices_and_features_and_offers_buttons(): void
    {
        $id = $this->start();
        $this->ai->push("I'm an AI assistant. Starter is \$50 + GST a month for the agency plus \$99 per agent.\n[[BOOK_DEMO]]\n[[DELETE_EVERYTHING]]");

        $this->postJson("/ask/{$id}/say", ['text' => 'How much is Starter?'])->assertOk()
            ->assertJsonPath('actions', ['BOOK_DEMO'])
            ->assertJsonPath('reply', "I'm an AI assistant. Starter is \$50 + GST a month for the agency plus \$99 per agent.");

        $system = $this->ai->calls[0]['system'];
        $this->assertStringContainsString('Starter: $149 + GST a month for the agency. 300 AI credits a month. One office getting started. Includes:', $system); // the seeded plans
        $this->assertStringContainsString('Auto-publish to socialrealestate.ai', $system);
        $this->assertStringContainsString('Answer only from the FACTS below', $system);
        $this->assertSame(2, count(BotConversation::query()->sole()->messages) - 1);
    }

    public function test_only_the_visitor_who_started_a_chat_can_use_it_and_chats_are_capped(): void
    {
        $id = $this->start();
        $this->flushSession();
        $this->postJson("/ask/{$id}/say", ['text' => 'Hello'])->assertNotFound();

        $id = $this->start();
        $c = BotConversation::query()->where('public_id', $id)->sole();
        $c->messages = array_fill(0, BotConversation::MAX_VISITOR_MESSAGES, ['role' => 'visitor', 'text' => 'hi', 'at' => now()->toIso8601String()]);
        $c->save();
        $this->postJson("/ask/{$id}/say", ['text' => 'One more'])->assertOk()->assertJsonPath('actions', ['BOOK_DEMO', 'TALK_TO_PERSON']);
        $this->assertSame([], $this->ai->calls);
    }

    public function test_a_visitor_books_a_demo_in_soldlys_calendar(): void
    {
        $id = $this->start();
        $this->ai->push('Happy to show you. [[BOOK_DEMO]]');
        $this->postJson("/ask/{$id}/say", ['text' => 'Can I see it?']);

        $days = $this->getJson('/ask/demo-times')->assertOk()->assertJsonPath('minutes', 30)->json('days');
        $this->assertSame('Monday 7 June', $days[0]['label']);
        $this->assertSame('12:00pm', $days[0]['slots'][0]['label']); // 4 hours' notice from 8am
        $start = $days[0]['slots'][0]['start'];

        $this->postJson("/ask/{$id}/demo", ['starts_at' => $start, 'name' => 'Pat Principal', 'email' => 'pat@harbour.test', 'agency_name' => 'Harbour Realty'])
            ->assertUnprocessable()->assertJsonValidationErrors('consent');
        $this->postJson("/ask/{$id}/demo", ['starts_at' => $start, 'name' => 'Pat Principal', 'email' => 'pat@harbour.test', 'agency_name' => 'Harbour Realty', 'consent' => true])
            ->assertOk()->assertJsonPath('reply', 'Your demo is booked for Monday 7 June, 12:00pm Sydney time. We’ve emailed you the invite.');

        $booking = DemoBooking::query()->sole();
        $enquiry = PartnerEnquiry::query()->sole();
        $this->assertSame(EnquiryType::Bot, $enquiry->type);
        $this->assertSame('Harbour Realty', $enquiry->agency_name);
        $this->assertStringContainsString('Demo booked for Monday 7 June, 12:00pm Sydney time.', (string) $enquiry->message);
        $this->assertStringContainsString('Visitor: Can I see it?', (string) $enquiry->message);
        $this->assertSame($enquiry->id, $booking->partner_enquiry_id);
        Notification::assertSentTo(new AnonymousNotifiable, DemoBooked::class, fn (DemoBooked $n, array $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'pat@harbour.test' && $n->forVisitor);
        Notification::assertSentTo(new AnonymousNotifiable, DemoBooked::class, fn (DemoBooked $n, array $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'hello@soldly.test' && ! $n->forVisitor);
        $this->assertStringContainsString('BEGIN:VEVENT', app(DemoCalendar::class)->ics($booking));

        // The time is taken now.
        $this->assertNotSame($start, $this->getJson('/ask/demo-times')->json('days.0.slots.0.start'));
        $this->postJson("/ask/{$id}/demo", ['starts_at' => $start, 'name' => 'Sam', 'email' => 'sam@x.test', 'consent' => true])->assertUnprocessable()->assertJsonValidationErrors('starts_at');
    }

    public function test_leaving_details_makes_one_enquiry_for_hq(): void
    {
        $id = $this->start();
        $this->postJson("/ask/{$id}/details", ['name' => 'Jo', 'email' => 'jo@x.test', 'consent' => true])->assertOk();
        $this->postJson("/ask/{$id}/details", ['name' => 'Jo', 'email' => 'jo@x.test', 'consent' => true])->assertOk();

        $this->assertSame(1, PartnerEnquiry::query()->count());
        $this->assertNotNull(BotConversation::query()->sole()->consent_at);
    }

    public function test_hq_sets_the_demo_hours_and_sees_booked_demos(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $hq = $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
        $hq->put('/admin/enquiries/demo-calendar', ['minutes' => 45, 'notice_hours' => 0, 'days_ahead' => 7, 'email' => 'sales@soldly.test',
            'hours' => ['1' => ['10:00', '11:30'], '2' => ['', '']]])->assertSessionHasNoErrors();

        $this->assertSame(['10:00am', '10:45am'], array_column(app(DemoCalendar::class)->slots()[0]['slots'], 'label'));
        $this->assertSame([], array_values(array_filter(app(DemoCalendar::class)->slots(), fn ($d) => str_starts_with($d['label'], 'Tuesday'))));
        $hq->get('/admin/enquiries')->assertInertia(fn (AssertableInertia $page) => $page->where('demoCalendar.minutes', 45)->has('demos', 0));
        $this->assertSame('sales@soldly.test', app(Settings::class)->get('demo.calendar')['email']);
    }

    public function test_the_widget_is_on_the_main_site_and_the_bot_name_follows_the_brand(): void
    {
        $this->assertSame('Ask SoldSolo', app(AskSoldly::class)->name());
        $this->get('/')->assertOk();
    }

    public function test_chats_without_consent_are_deleted_after_90_days(): void
    {
        $this->start();
        $id = $this->start();
        $this->postJson("/ask/{$id}/details", ['name' => 'Jo', 'email' => 'jo@x.test', 'consent' => true]);
        Carbon::setTestNow(now()->addDays(91));

        $this->artisan('soldly:bots:prune')->assertSuccessful();

        $this->assertSame([$id], BotConversation::query()->pluck('public_id')->all());
    }
}
