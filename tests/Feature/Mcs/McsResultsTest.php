<?php

namespace Tests\Feature\Mcs;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Mcs\McsCard;
use App\Domain\Mcs\McsPartner;
use App\Domain\Mcs\McsResults;
use App\Domain\Mcs\McsWeeklySummary;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 35.5: MCS results for HQ, A/B tests, projects won, weekly summary and CSV. */
class McsResultsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $principal;

    private User $agent;

    private McsCard $card;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 11:00:00', 'Australia/Sydney'));
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $agency = Agency::factory()->create(['licence_state' => 'wa']);
        $this->principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create(['created_at' => now()->subDays(30)]);
        $this->agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create(['created_at' => now()->subDays(30)]);
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $mcs = app(McsPartner::class);
        $mcs->save(['enabled' => true, 'booking_url' => 'https://calendly.com/mcs/free-call', 'ab_min_shown' => 20], $this->admin);
        $this->card = $mcs->saveCard(null, ['headline' => 'Got a business idea?', 'body' => 'We build apps for any industry.', 'angle' => 'apps_saas']);
    }

    private function event(User $user, string $event, ?int $cardId = null, int $times = 1): void
    {
        for ($i = 0; $i < $times; $i++) {
            app(McsPartner::class)->record($user, null, $event, $cardId);
        }
    }

    public function test_funnel_counts_and_rates_by_theme_kind_size_and_state(): void
    {
        $this->event($this->principal, 'shown', $this->card->id, 4);
        $this->event($this->principal, 'book_clicked', $this->card->id);
        $this->event($this->agent, 'shown', $this->card->id, 2);
        $this->event($this->agent, 'later', $this->card->id);

        $results = app(McsResults::class);
        $byTheme = $results->funnel(now()->subDay(), now()->addMinute(), 'angle');
        $this->assertSame('apps_saas', $byTheme[0]['group']);
        $this->assertSame(6, $byTheme[0]['shown']);
        $this->assertEquals(16.7, $byTheme[0]['book_rate']);

        $byKind = collect($results->funnel(now()->subDay(), now()->addMinute(), 'kind'))->keyBy('group');
        $this->assertSame(4, $byKind['Agency']['shown']);
        $this->assertSame(1, $byKind['Agent']['later']);
        $this->assertSame('2–5', $results->funnel(now()->subDay(), now()->addMinute(), 'size')[0]['group']);
        $this->assertSame('WA', $results->funnel(now()->subDay(), now()->addMinute(), 'region')[0]['group']);
        $this->assertSame('Got a business idea?', $results->funnel(now()->subDay(), now()->addMinute(), 'card')[0]['group']);
    }

    public function test_bookings_are_credited_to_the_card_they_clicked(): void
    {
        $this->event($this->principal, 'book_clicked', $this->card->id);
        app(McsPartner::class)->booked(['payload' => ['email' => $this->principal->email]]);
        $this->assertDatabaseHas('mcs_events', ['user_id' => $this->principal->id, 'event' => 'booked', 'card_id' => $this->card->id, 'angle' => 'apps_saas']);
    }

    public function test_reach_counts_accounts_that_have_seen_and_engaged(): void
    {
        $this->event($this->principal, 'shown', $this->card->id);
        DB::table('mcs_events')->insert(['user_id' => $this->agent->id, 'event' => 'referral_click', 'created_at' => now()]);
        $month = app(McsResults::class)->reach(1)[0];
        $this->assertSame(2, $month['accounts']); // HQ staff aren't counted
        $this->assertSame(1, $month['seen']);
        $this->assertEquals(50.0, $month['seen_pct']);
        $this->assertSame(1, $month['engaged']);
    }

    public function test_ab_versions_split_evenly_and_the_better_one_wins(): void
    {
        $b = app(McsPartner::class)->saveCard(null, ['headline' => 'Thinking about an app?', 'body' => 'We build apps for any industry.', 'ab_against' => $this->card->id]);
        $this->assertSame('ab'.$this->card->id, $b->ab_group);
        $this->assertSame('apps_saas', $b->angle);

        // Each person always sees one version, chosen evenly by account.
        $users = collect([$this->principal, $this->agent, ...User::factory()->count(4)->create()]);
        $seen = $users->map(fn (User $u) => app(McsPartner::class)->nextCard($u)?->id)->countBy();
        $this->assertEquals([$this->card->id => 3, $b->id => 3], $seen->sortKeys()->all());

        // Not decided until each version has been shown enough.
        $this->event($this->principal, 'shown', $this->card->id, 20);
        $this->event($this->agent, 'shown', $b->id, 19);
        $this->assertSame([], app(McsResults::class)->decideTests());

        $this->event($this->agent, 'shown', $b->id);
        $this->event($this->agent, 'book_clicked', $b->id, 3);
        $this->event($this->principal, 'book_clicked', $this->card->id);
        $this->artisan('soldly:mcs:results')->expectsOutput('1 A/B tests decided.')->assertSuccessful();
        $this->assertFalse($this->card->fresh()?->active);
        $this->assertNotNull($this->card->fresh()?->ab_retired_at);
        $this->assertTrue($b->fresh()?->active);
    }

    public function test_hq_records_projects_and_sees_revenue_by_theme(): void
    {
        $this->actingAs($this->admin)->post('/admin/mcs/projects', ['title' => 'Booking app', 'value' => '25000', 'won_on' => '2027-03-01', 'source' => 'card',
            'card_id' => $this->card->id, 'client_email' => $this->principal->email])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/mcs/projects', ['title' => 'Shop', 'value' => '8000', 'won_on' => '2027-03-02', 'source' => 'referral',
            'referrer_email' => $this->agent->email])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('mcs_projects', ['title' => 'Booking app', 'value_cents' => 2_500_000, 'angle' => 'apps_saas', 'user_id' => $this->principal->id]);
        $this->assertDatabaseHas('mcs_projects', ['title' => 'Shop', 'referrer_user_id' => $this->agent->id, 'angle' => null]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'mcs.project_recorded']);

        $this->actingAs($this->admin)->get('/admin/mcs/results?from=2027-02-01&to=2027-03-10')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/mcs-results')->has('reach', 12)->has('projects', 2)
            ->where('revenue.0.group', 'apps_saas')->where('revenue.0.value_cents', 2_500_000)->where('revenue.1.group', 'Referral'));

        $this->actingAs($this->admin)->post('/admin/mcs/projects', ['title' => 'Later', 'value' => '1', 'won_on' => now()->addDays(3)->toDateString(), 'source' => 'other'])
            ->assertSessionHasErrors('won_on');
    }

    public function test_only_super_admins_record_projects_and_support_can_view(): void
    {
        $support = User::factory()->support()->withTwoFactor()->create();
        $this->actingAs($support)->get('/admin/mcs/results')->assertOk();
        $this->actingAs($support)->post('/admin/mcs/projects', ['title' => 'X', 'value' => 1, 'won_on' => '2027-03-01', 'source' => 'other'])->assertForbidden();
        $this->actingAs($this->principal)->get('/admin/mcs/results')->assertForbidden();
    }

    public function test_csv_export_guards_against_formulas(): void
    {
        $evil = app(McsPartner::class)->saveCard(null, ['headline' => '=HYPERLINK("x")', 'body' => 'We build apps for any industry.']);
        $this->event($this->principal, 'shown', $evil->id);
        $res = $this->actingAs($this->admin)->get('/admin/mcs/results.csv?by=card&from=2027-03-01&to=2027-03-10')->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('Content-Type'));
        $csv = $res->getContent();
        $this->assertStringStartsWith('Card,Shown,Opened', (string) $csv);
        $this->assertStringContainsString("'=HYPERLINK", (string) $csv);
    }

    public function test_weekly_summary_goes_to_super_admins(): void
    {
        Notification::fake();
        $this->event($this->principal, 'shown', $this->card->id, 10);
        $this->event($this->principal, 'book_clicked', $this->card->id);
        $this->artisan('soldly:mcs:results --email')->expectsOutput('Summary sent to 1 people.')->assertSuccessful();
        Notification::assertSentTo($this->admin, McsWeeklySummary::class, function (McsWeeklySummary $n) {
            $mail = $n->toMail($this->admin);

            return $n->s['shown'] === 10 && $n->s['best'] === 'apps_saas' && str_contains((string) $mail->subject, '10 cards shown');
        });
    }
}
