<?php

namespace Tests\Feature\Recognition;

use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\LessonProgress;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Recognition\Models\Recognition;
use App\Domain\Recognition\Recognitions;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 42.7: fortnightly recognition from HQ to the agency and from the principal to each agent. */
class RecognitionTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $star;

    private User $quiet;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->star = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Star']);
        $this->quiet = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Quinn Quiet']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_periods_end_on_the_15th_and_the_last_day_of_the_month(): void
    {
        $r = app(Recognitions::class);
        [$s, $e] = $r->endedToday(Carbon::parse('2026-12-16', Recognitions::TZ));
        $this->assertSame(['2026-12-01', '2026-12-15'], [$s->toDateString(), $e->toDateString()]);
        [$s, $e] = $r->endedToday(Carbon::parse('2027-03-01', Recognitions::TZ));
        $this->assertSame(['2027-02-16', '2027-02-28'], [$s->toDateString(), $e->toDateString()]);
        $this->assertNull($r->endedToday(Carbon::parse('2026-12-17', Recognitions::TZ)));
    }

    public function test_only_real_wins_are_recognised_and_running_twice_changes_nothing(): void
    {
        $this->wins();
        $this->artisan('soldly:recognition:prepare', ['--date' => '2026-12-16'])->expectsOutput('Agency notes: 1, agent drafts: 1.')->assertSuccessful();
        $this->artisan('soldly:recognition:prepare', ['--date' => '2026-12-16'])->expectsOutput('Agency notes: 0, agent drafts: 0.')->assertSuccessful();
        $this->artisan('soldly:recognition:prepare', ['--date' => '2026-12-17'])->expectsOutput('No period ended today.');

        $draft = Recognition::query()->where('kind', 'agent')->sole();
        $this->assertSame($this->star->id, $draft->user_id, 'Quinn had no wins, so no note');
        $this->assertSame('draft', $draft->status);
        $this->assertSame(['listings_live' => 1, 'sold' => 1, 'lessons' => 2], array_filter($draft->stats));
        $this->assertSame('Well done, Sam. In the last fortnight: a new listing went live, a home sold and 2 Academy lessons finished. Thank you for the work behind every one of these.', $draft->text);

        $team = Recognition::query()->where('kind', 'agency')->sole();
        $this->assertSame('sent', $team->status);
        $this->assertStringContainsString('congratulations, Harbour Realty', $team->text);
        $this->assertStringContainsString('1 person on your team had wins', $team->text);
    }

    public function test_the_principal_sees_the_agency_note_once_and_agents_see_nothing_until_sent(): void
    {
        $this->wins();
        $this->artisan('soldly:recognition:prepare', ['--date' => '2026-12-16']);

        $this->actingAs($this->star)->getJson('/agent/recognition/latest')->assertJson(['recognition' => null]);

        $rec = $this->actingAs($this->principal)->getJson('/agency/recognition/latest')->json('recognition');
        $this->assertSame('agency', $rec['kind']);
        $this->assertContains(['label' => 'Homes sold', 'value' => 1], $rec['stats']);
        $this->postJson("/agency/recognition/{$rec['id']}/seen")->assertOk();
        $this->getJson('/agency/recognition/latest')->assertJson(['recognition' => null]);
    }

    public function test_the_principal_adds_a_line_and_sends_it_signed(): void
    {
        $this->wins();
        $this->artisan('soldly:recognition:prepare', ['--date' => '2026-12-16']);
        $draft = Recognition::query()->where('kind', 'agent')->sole();

        $this->actingAs($this->principal)->get('/agency/recognition')->assertInertia(fn (AssertableInertia $p) => $p->component('recognition/manage')
            ->where('period', '1–15 Dec 2026')->has('agents', 1)->where('agents.0.status', 'draft')->where('signer', 'Pat Principal'));

        $this->put('/agency/recognition/send', ['ids' => [$draft->id], 'notes' => [$draft->id => '  That Saturday auction was brilliant. ']])->assertSessionHasNoErrors();

        $rec = $this->actingAs($this->star)->getJson('/agent/recognition/latest')->json('recognition');
        $this->assertSame(['agent', 'That Saturday auction was brilliant.', 'Pat Principal'], [$rec['kind'], $rec['note'], $rec['from']]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'recognition.sent']);
    }

    public function test_agents_cannot_send_or_open_others_recognition(): void
    {
        $this->wins();
        $this->artisan('soldly:recognition:prepare', ['--date' => '2026-12-16']);
        $draft = Recognition::query()->where('kind', 'agent')->sole();
        $team = Recognition::query()->where('kind', 'agency')->sole();

        $this->actingAs($this->quiet)->postJson("/agent/recognition/{$draft->id}/seen")->assertForbidden();
        $this->actingAs($this->quiet)->postJson("/agent/recognition/{$team->id}/seen")->assertForbidden();
        $this->actingAs($this->star)->put('/agency/recognition/send', ['ids' => [$draft->id]])->assertForbidden();

        $other = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Principal)->create();
        $this->actingAs($other)->put('/agency/recognition/send', ['ids' => [$draft->id]]);
        $this->assertSame('draft', $draft->fresh()->status, 'another agency cannot send it');
    }

    public function test_hq_and_the_agency_can_switch_it_off(): void
    {
        $this->wins();
        $this->agency->forceFill(['recognition_on' => false])->save();
        $this->artisan('soldly:recognition:prepare', ['--date' => '2026-12-16'])->expectsOutput('Agency notes: 0, agent drafts: 0.');

        $this->agency->forceFill(['recognition_on' => true])->save();
        app(Settings::class)->set('recognition.enabled', false);
        $this->artisan('soldly:recognition:prepare', ['--date' => '2026-12-16'])->expectsOutput('Agency notes: 0, agent drafts: 0.');

        $this->actingAs($this->principal)->put('/agency/recognition/team', ['on' => false])->assertSessionHasNoErrors();
        $this->assertFalse($this->agency->fresh()->recognition_on);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->put('/admin/academy/settings', ['recognition' => true])->assertSessionHasNoErrors();
        $this->assertTrue((bool) app(Settings::class)->get('recognition.enabled'));
    }

    /** Sam's real fortnight (1–15 Dec): a listing, a sale, two lessons. Quinn's only win falls outside it. */
    private function wins(): void
    {
        Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->star->id, 'listed_at' => Carbon::parse('2026-12-03 10:00', Recognitions::TZ)->utc()]);
        Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->star->id, 'listed_at' => Carbon::parse('2026-11-01', Recognitions::TZ)->utc(), 'sold_at' => Carbon::parse('2026-12-15 21:00', Recognitions::TZ)->utc()]);
        Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->quiet->id, 'listed_at' => Carbon::parse('2026-12-16 09:00', Recognitions::TZ)->utc()]);
        $course = Course::query()->create(['title' => 'Negotiation', 'slug' => 'negotiation', 'topic' => 'negotiation', 'status' => 'published']);
        foreach ([2, 9] as $i => $day) {
            $lesson = $course->lessons()->create(['title' => "Lesson {$i}", 'minutes' => 5, 'position' => $i]);
            LessonProgress::query()->create(['user_id' => $this->star->id, 'lesson_id' => $lesson->id, 'agency_id' => $this->agency->id, 'completed_at' => Carbon::parse("2026-12-0{$day} 12:00", Recognitions::TZ)->utc()]);
        }
        Carbon::setTestNow(Carbon::parse('2026-12-16 06:10', Recognitions::TZ));
    }
}
