<?php

namespace Tests\Feature\Ai;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\Bot\Models\BotConversation;
use App\Domain\Ai\Bot\TenantBot;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Booking\Booking;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 39.3: the website bot on an agency's site and its agents' sites. */
class TenantBotTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'http://harbour.stores.soldly.test';

    private Agency $agency;

    private User $principal;

    private User $sam;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        Notification::fake();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
        Carbon::setTestNow(Carbon::parse('2027-06-07 08:00', 'Australia/Sydney')); // a Monday
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'licence_state' => 'NSW', 'phone' => '02 9000 1234']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => null, 'status' => ListingStatus::Active, 'listed_at' => now(), 'lead_agent_id' => $this->sam->id,
            'street_number' => '12', 'street_name' => 'Ocean Pde', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'bedrooms' => 3]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function start(?string $agent = null): string
    {
        return (string) $this->postJson(self::SITE.'/bot/start', $agent !== null ? ['agent' => $agent] : [])->assertOk()->json('id');
    }

    public function test_it_answers_from_the_agencys_own_homes_and_answers_using_one_credit_a_chat(): void
    {
        app(TenantBot::class)->save($this->agency->id, ['enabled' => true, 'name' => 'Harbour Helper', 'greeting' => null, 'lead_user_id' => null, 'faq' => 'Q: Are appraisals free? A: Yes.']);
        $this->ai->push('I’m an AI assistant. We have a 3-bedroom home in Manly. [[BOOK_APPRAISAL]]')->push('Yes, appraisals are free.');

        $id = (string) $this->postJson(self::SITE.'/bot/start')->assertOk()->assertJsonPath('name', 'Harbour Helper')->json('id');
        $this->postJson(self::SITE."/bot/{$id}/say", ['text' => 'What do you have in Manly?'])->assertOk()->assertJsonPath('actions', ['BOOK_APPRAISAL']);
        $this->postJson(self::SITE."/bot/{$id}/say", ['text' => 'Are appraisals free?'])->assertOk()->assertJsonPath('reply', 'Yes, appraisals are free.');

        $facts = $this->ai->calls[0]['system'];
        $this->assertStringContainsString('Ocean Pde, Manly', $facts);
        $this->assertStringContainsString('3 beds', $facts);
        $this->assertStringContainsString('Q: Are appraisals free? A: Yes.', $facts);
        $this->assertStringContainsString('AGENTS: ', $facts);
        $this->assertSame(1, (int) DB::table('agency_ai_credits')->where('agency_id', $this->agency->id)->where('source', 'website_bot')->sum('credits'));
    }

    public function test_with_no_credits_it_still_books_and_takes_details_without_chatting(): void
    {
        app(Settings::class)->set('ai_credits.included', ['starter' => 0]);
        $id = $this->start();

        $this->postJson(self::SITE."/bot/{$id}/say", ['text' => 'Hello'])->assertOk()->assertJsonPath('actions', ['BOOK_CALL', 'BOOK_APPRAISAL', 'TALK_TO_PERSON']);
        $this->assertSame([], $this->ai->calls);
        $this->assertTrue(BotConversation::query()->sole()->meta['no_credits']);
    }

    public function test_a_visitor_books_an_appraisal_with_the_agent_whose_site_it_is(): void
    {
        AgentSite::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'slug' => 'sam-agent', 'published' => true]);
        $id = $this->start('sam-agent');

        $days = $this->getJson(self::SITE."/bot/{$id}/times?kind=appraisal")->assertOk()->json('days');
        $start = $days[0]['slots'][0]['start'];
        $this->postJson(self::SITE."/bot/{$id}/book", ['kind' => 'appraisal', 'starts_at' => $start, 'name' => 'Olive Owner', 'email' => 'olive@x.test'])
            ->assertUnprocessable()->assertJsonValidationErrors('consent');
        $this->postJson(self::SITE."/bot/{$id}/book", ['kind' => 'appraisal', 'starts_at' => $start, 'name' => 'Olive Owner', 'email' => 'olive@x.test', 'address' => '4 Bay St, Manly', 'consent' => true])
            ->assertOk()->assertJsonPath('reply', fn (string $r) => str_starts_with($r, 'Booked: appraisal at your home with Sam Agent on '));

        $booking = Booking::query()->sole();
        $this->assertSame($this->sam->id, $booking->user_id);
        $this->assertSame('website_bot', $booking->source);
        $this->assertSame('booked', BotConversation::query()->sole()->outcome);
    }

    public function test_talk_to_a_person_lands_in_the_inbox_for_the_chosen_agent_with_the_chat(): void
    {
        app(TenantBot::class)->save($this->agency->id, ['enabled' => true, 'name' => null, 'greeting' => null, 'lead_user_id' => $this->sam->id, 'faq' => null]);
        $id = $this->start();
        $this->ai->push('Happy to help. [[TALK_TO_PERSON]]');
        $this->postJson(self::SITE."/bot/{$id}/say", ['text' => 'Can someone call me about selling?']);

        $this->postJson(self::SITE."/bot/{$id}/details", ['name' => 'Olive Owner', 'email' => 'olive@x.test', 'phone' => '0400 000 000', 'consent' => true])
            ->assertOk()->assertJsonPath('reply', 'Thanks, Olive. Sam Agent will get back to you soon.');

        $enquiry = Enquiry::acrossAgencies()->sole();
        $this->assertSame($this->sam->id, $enquiry->assigned_to);
        $this->assertStringContainsString('Visitor: Can someone call me about selling?', (string) $enquiry->message);
        $this->assertSame('handed_over', BotConversation::query()->sole()->status);
    }

    public function test_chats_stay_with_their_visitor_and_their_agency_and_the_bot_can_be_switched_off(): void
    {
        $id = $this->start();
        $other = Agency::factory()->create();
        Storefront::query()->create(['agency_id' => $other->id, 'name' => 'Other', 'slug' => 'other']);
        $this->postJson("http://other.stores.soldly.test/bot/{$id}/say", ['text' => 'Hi'])->assertNotFound();
        $this->flushSession();
        $this->postJson(self::SITE."/bot/{$id}/say", ['text' => 'Hi'])->assertNotFound();

        app(TenantBot::class)->save($this->agency->id, ['enabled' => false, 'name' => null, 'greeting' => null, 'lead_user_id' => null, 'faq' => null]);
        $this->postJson(self::SITE.'/bot/start')->assertNotFound();
        $this->assertNull(Storefront::query()->where('slug', 'harbour')->sole()->toPublicArray()['bot']);
    }

    public function test_the_principal_sets_the_bot_up(): void
    {
        $this->actingAs($this->principal)->get('/agency/website-bot')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/website-bot')->where('settings.name', 'Ask SoldSolo')->where('settings.enabled', true)->has('team', 2));
        $this->actingAs($this->principal)->put('/agency/website-bot', ['enabled' => true, 'name' => 'Ask Harbour', 'greeting' => 'G’day!', 'lead_user_id' => $this->sam->id, 'faq' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame(['name' => 'Ask Harbour'], Storefront::query()->where('slug', 'harbour')->sole()->toPublicArray()['bot']);

        $outsider = User::factory()->create();
        $this->actingAs($this->principal)->put('/agency/website-bot', ['enabled' => true, 'lead_user_id' => $outsider->id])->assertSessionHasErrors('lead_user_id');
        $this->actingAs($this->sam)->get('/agency/website-bot')->assertForbidden();
    }
}
