<?php

namespace Tests\Feature\Mcs;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Mcs\McsCard;
use App\Domain\Mcs\McsPartner;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 35.3: the MCS partner card, Idea check and Recommend MCS. */
class McsPartnerTest extends TestCase
{
    use RefreshDatabase;

    private User $principal;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 11:00:00', 'Australia/Sydney')); // a Wednesday
        config(['inertia.ssr.enabled' => false]);
        Storage::fake('public');
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->principal = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Principal)->create(['name' => 'Wes Principal', 'email' => 'wes@bay.com.au', 'created_at' => now()->subDays(30)]);
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $mcs = app(McsPartner::class);
        $mcs->save(['enabled' => true, 'booking_url' => 'https://calendly.com/mcs/free-call'], $this->admin);
        $mcs->saveCard(null, ['headline' => 'Got a business idea?', 'body' => 'We build apps and platforms for any industry.']);
        $mcs->saveCard(null, ['headline' => 'Need a technology partner?', 'body' => 'AI and automation for any business.']);
    }

    private function card(string $path = '/agency'): mixed
    {
        $props = $this->actingAs($this->principal)->get($path)->assertOk()->viewData('page')['props'] ?? [];

        return $props['auth']['mcsCard'] ?? null;
    }

    public function test_the_card_shows_once_a_period_rotates_and_respects_never(): void
    {
        $first = $this->card();
        $this->assertSame('Got a business idea?', $first['headline'] ?? null);
        $this->actingAs($this->principal)->postJson('/agency/mcs/events', ['event' => 'shown', 'card_id' => $first['id']])->assertOk();
        $this->assertNull($this->card()); // not again this period

        $this->travel(21)->days(); // a Wednesday again
        $this->assertSame('Need a technology partner?', $this->card()['headline'] ?? null); // the one not seen yet

        $this->actingAs($this->principal)->postJson('/agency/mcs/events', ['event' => 'never'])->assertOk();
        $this->travel(63)->days();
        $this->assertNull($this->card());
        $this->actingAs($this->principal)->postJson('/agency/mcs/events', ['event' => 'show_again'])->assertOk();
        $this->assertNotNull($this->card());
    }

    public function test_never_on_key_pages_for_new_accounts_or_for_staff_and_only_when_switched_on(): void
    {
        $this->actingAs($this->principal)->get('/agency/billing')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('auth.mcsCard', null));
        $new = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Principal)->create();
        $this->actingAs($new)->get('/agency')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.mcsCard', null));
        $this->assertNull($this->card('/agency/ideas')); // only on the dashboard
        $this->travel(3)->days(); // Saturday
        $this->assertNull($this->card());
        $this->travel(2)->days();
        app(McsPartner::class)->save(['enabled' => false], $this->admin);
        $this->assertNull($this->card());
    }

    public function test_booking_shares_name_and_email_only_with_the_tick(): void
    {
        $without = $this->actingAs($this->principal)->postJson('/agency/mcs/events', ['event' => 'book_clicked', 'share' => false])->json('url');
        $this->assertStringStartsWith('https://calendly.com/mcs/free-call?', $without);
        $this->assertStringNotContainsString('wes%40bay.com.au', $without);
        $with = $this->actingAs($this->principal)->postJson('/agency/mcs/events', ['event' => 'book_clicked', 'share' => true])->json('url');
        $this->assertStringContainsString('email=wes%40bay.com.au', $with);
        $this->assertSame(2, DB::table('mcs_events')->where('event', 'book_clicked')->count());
    }

    public function test_mcs_never_offers_what_soldsolo_sells(): void
    {
        $this->actingAs($this->admin)->post('/admin/mcs/cards', ['headline' => 'A better CRM for your agency', 'body' => 'Manage your listings.'])->assertSessionHasErrors('body');
        $this->actingAs($this->admin)->post('/admin/mcs/settings', ['website' => 'https://www.mayuraconsultancy.com', 'promise' => 'Free first call.', 'about' => 'We build real estate portals.',
            'cadence_days' => 21, 'quiet_days' => 7, 'weekly_rate_low' => 2500, 'weekly_rate_high' => 4500])->assertSessionHasErrors('about');

        $result = $this->actingAs($this->principal)->postJson('/agency/mcs/idea-check', ['idea' => 'A portal for private property sales with listings and buyer leads.'])->assertOk()->json();
        $this->assertSame('blocked', $result['status']);
    }

    public function test_idea_check_sizes_an_idea_with_hq_rates_never_ai_prices(): void
    {
        $ai = (new FakeAiClient)->push(json_encode(['summary' => 'A booking and payments app for a physio clinic.', 'what_it_needs' => ['Bookings', 'Payments'],
            'stages' => [['name' => 'Design', 'weeks' => 2], ['name' => 'Build', 'weeks' => 6], ['name' => 'Launch', 'weeks' => 2]], 'questions' => ['Who books?']]) ?: '');
        $this->app->instance(AiClient::class, $ai);

        $result = $this->actingAs($this->principal)->postJson('/agency/mcs/idea-check', ['idea' => 'An app for my partner\'s physio clinic so patients can book and pay.'])->assertOk()->json();
        $this->assertSame('done', $result['status']);
        $this->assertSame(['low' => 8, 'high' => 13], $result['result']['weeks']);
        $this->assertSame(['low' => 20000, 'high' => 59000], $result['result']['cost']); // 8 × $2,500 and 13 × $4,500, rounded
        $this->assertStringNotContainsString('physio', json_encode($ai->calls[0]['system'] ?? '') ?: '');
    }

    public function test_recommend_mcs_links_and_booking_webhooks_credit_the_referrer(): void
    {
        $page = $this->actingAs($this->principal)->get('/agency/mcs')->assertOk()->viewData('page')['props'];
        $ref = basename((string) $page['referral_url']);

        $this->get("/mcs/r/{$ref}")->assertRedirect('https://calendly.com/mcs/free-call?utm_source=soldsolo&utm_medium=referral&utm_content='.$ref);
        $secret = app(McsPartner::class)->webhookSecret();
        $this->postJson('/webhooks/mcs/booking/wrongsecretwrongsecretwrongsecret00', ['payload' => ['email' => 'friend@cafe.com.au']])->assertNotFound();
        $this->postJson("/webhooks/mcs/booking/{$secret}", ['event' => 'invitee.created', 'payload' => ['email' => 'friend@cafe.com.au', 'tracking' => ['utm_content' => $ref]]])->assertOk();

        $this->assertSame(['referral_booked' => 1, 'referral_click' => 1], DB::table('mcs_events')->where('user_id', $this->principal->id)
            ->whereIn('event', ['referral_click', 'referral_booked'])->groupBy('event')->selectRaw('event, count(*) as n')->pluck('n', 'event')->map(fn ($n) => (int) $n)->sortKeys()->all());
        $this->actingAs($this->principal)->get('/agency/mcs')->assertInertia(fn (AssertableInertia $p) => $p->where('referrals.booked', 1)->where('referrals.clicks', 1));
    }

    public function test_hq_sets_up_the_card_and_support_can_only_look(): void
    {
        $this->actingAs($this->admin)->post('/admin/mcs/settings', [
            'enabled' => true, 'website' => 'https://www.mayuraconsultancy.com', 'booking_url' => 'https://calendly.com/mcs/30min', 'promise' => 'Free first call.',
            'about' => 'We build apps for any industry.', 'cadence_days' => 30, 'quiet_days' => 7, 'weekly_rate_low' => 2000, 'weekly_rate_high' => 4000,
            'logo' => UploadedFile::fake()->image('mcs.png'),
        ])->assertSessionHasNoErrors();
        $settings = app(McsPartner::class)->settings();
        $this->assertSame(30, $settings['cadence_days']);
        $this->assertStringContainsString('/storage/mcs/', (string) $settings['logo']);

        $support = User::factory()->support()->withTwoFactor()->create();
        $this->actingAs($support)->get('/admin/mcs')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('cards', 2));
        $this->actingAs($support)->post('/admin/mcs/cards', ['headline' => 'Hi', 'body' => 'There'])->assertForbidden();
        $this->assertSame(2, McsCard::query()->count());
    }
}
