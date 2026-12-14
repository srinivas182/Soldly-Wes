<?php

namespace Tests\Feature\Mcs;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Mcs\McsPartner;
use App\Domain\Mcs\McsResearch;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 35.4: tailored MCS cards from background research, HQ review, and timing. */
class McsTailoredTest extends TestCase
{
    use RefreshDatabase;

    private User $principal;

    private User $admin;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 11:00:00', 'Australia/Sydney')); // a Wednesday
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
        $this->principal = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Principal)->create(['created_at' => now()->subDays(30)]);
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $mcs = app(McsPartner::class);
        $mcs->save(['enabled' => true, 'booking_url' => 'https://calendly.com/mcs/free-call'], $this->admin);
        $mcs->saveCard(null, ['headline' => 'Got a business idea?', 'body' => 'We build apps and platforms for any industry.']);
    }

    private function reply(string $angle, string $headline, string $body): void
    {
        $this->ai->push((string) json_encode(['profile' => 'A growing team across two regions.', 'angle' => $angle, 'headline' => $headline, 'body' => $body]));
    }

    /** @return array<string, mixed>|null */
    private function card(string $path = '/agency'): ?array
    {
        return $this->actingAs($this->principal)->get($path)->assertOk()->viewData('page')['props']['auth']['mcsCard'] ?? null;
    }

    public function test_research_sends_only_aggregate_facts_and_a_card_in_a_review_theme_waits_for_hq(): void
    {
        $this->reply('ai_automation', 'Spending evenings on admin?', 'MCS builds AI helpers that take repetitive work off a growing team.');
        $id = app(McsResearch::class)->generate($this->principal);

        $this->assertNotNull($id);
        $sent = json_decode($this->ai->calls[0]['content'][0]['text'], true);
        $this->assertSame('principal', $sent['facts']['role']);
        $this->assertArrayNotHasKey('email', $sent['facts']);
        $this->assertStringNotContainsString((string) $this->principal->email, $this->ai->calls[0]['content'][0]['text']);
        $this->assertDatabaseHas('mcs_profiles', ['id' => $id, 'status' => 'pending', 'angle' => 'ai_automation']);
        // Not shown until HQ approves: they see the general card instead.
        $this->assertSame('Got a business idea?', $this->card()['headline']);

        $this->actingAs($this->admin)->post("/admin/mcs/profiles/{$id}/review", ['decision' => 'approve', 'headline' => 'Evenings back for your team'])->assertRedirect();
        $card = $this->card();
        $this->assertSame('Evenings back for your team', $card['headline']);
        $this->assertSame($id, $card['profile_id']);
        $this->assertNull($card['id']);
    }

    public function test_cards_that_compete_with_soldsolo_or_contain_amounts_are_blocked(): void
    {
        DB::table('mcs_angles')->update(['mode' => 'auto']);
        $this->reply('apps_saas', 'A better CRM for your listings', 'MCS can build you a CRM.');
        $id = app(McsResearch::class)->generate($this->principal);
        $this->assertDatabaseHas('mcs_profiles', ['id' => $id, 'status' => 'blocked']);
        $this->assertNull(app(McsResearch::class)->cardFor($this->principal));

        $this->reply('apps_saas', 'Launch your app', 'From $5000 we build it in 30 days.');
        app(McsResearch::class)->generate($this->principal);
        $this->assertDatabaseHas('mcs_profiles', ['id' => $id, 'status' => 'blocked', 'blocked_reason' => 'Contains an amount or a number']);

        $this->reply('not_a_theme', 'Launch your app', 'We build apps for any industry.');
        app(McsResearch::class)->generate($this->principal);
        $this->assertDatabaseHas('mcs_profiles', ['id' => $id, 'status' => 'blocked', 'blocked_reason' => 'No approved theme chosen']);
    }

    public function test_hq_cannot_approve_an_edit_that_competes(): void
    {
        $this->reply('side_business', 'Thinking about a side business?', 'MCS helps turn an idea into a working product.');
        $id = app(McsResearch::class)->generate($this->principal);
        $this->actingAs($this->admin)->post("/admin/mcs/profiles/{$id}/review", ['decision' => 'approve', 'body' => 'We build agency websites.'])->assertSessionHasErrors('body');
        $this->assertDatabaseHas('mcs_profiles', ['id' => $id, 'status' => 'pending']);
    }

    public function test_auto_themes_show_straight_away_and_pausing_a_theme_falls_back_to_general_cards(): void
    {
        DB::table('mcs_angles')->where('key', 'community_training')->update(['mode' => 'auto']);
        $this->reply('community_training', 'Training a bigger team?', 'MCS builds simple learning apps for teams and communities.');
        app(McsResearch::class)->generate($this->principal);
        $this->assertSame('Training a bigger team?', $this->card()['headline']);
        $this->assertSame('community_training', $this->card()['angle']);

        $angle = (int) DB::table('mcs_angles')->where('key', 'community_training')->value('id');
        $this->actingAs($this->admin)->put("/admin/mcs/angles/{$angle}", ['mode' => 'paused'])->assertRedirect();
        $this->assertSame('Got a business idea?', $this->card()['headline']);
    }

    public function test_cards_expire_after_45_days(): void
    {
        DB::table('mcs_angles')->update(['mode' => 'auto']);
        $this->reply('apps_saas', 'Got an app idea?', 'MCS builds apps for any industry.');
        app(McsResearch::class)->generate($this->principal);
        $this->assertNotNull(app(McsResearch::class)->cardFor($this->principal));
        $this->travel(46)->days();
        $this->assertNull(app(McsResearch::class)->cardFor($this->principal));
    }

    public function test_events_record_the_theme_and_tailored_card(): void
    {
        DB::table('mcs_angles')->update(['mode' => 'auto']);
        $this->reply('apps_saas', 'Got an app idea?', 'MCS builds apps for any industry.');
        $id = app(McsResearch::class)->generate($this->principal);
        $this->actingAs($this->principal)->postJson('/agency/mcs/events', ['event' => 'shown', 'profile_id' => $id])->assertOk();
        $this->assertDatabaseHas('mcs_events', ['user_id' => $this->principal->id, 'event' => 'shown', 'profile_id' => $id, 'angle' => 'apps_saas']);

        // Someone else's card id is ignored.
        $other = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Principal)->create();
        $this->actingAs($other)->postJson('/agency/mcs/events', ['event' => 'shown', 'profile_id' => $id])->assertOk();
        $this->assertDatabaseHas('mcs_events', ['user_id' => $other->id, 'profile_id' => null]);
    }

    public function test_research_command_and_milestones(): void
    {
        DB::table('mcs_angles')->update(['mode' => 'auto']);
        $this->reply('apps_saas', 'Got an app idea?', 'MCS builds apps for any industry.');
        $this->artisan('soldly:mcs:research')->expectsOutput('Wrote 1 cards.')->assertSuccessful();
        // No milestone yet, so the weekly run writes nothing.
        $this->artisan('soldly:mcs:research --milestones')->expectsOutput('Wrote 0 cards.')->assertSuccessful();
    }

    public function test_opted_out_people_and_staff_are_never_researched(): void
    {
        $this->principal->forceFill(['mcs_opted_out_at' => now()])->save();
        $this->assertNull(app(McsResearch::class)->generate($this->principal));
        $this->assertSame([], $this->ai->calls);
        $this->assertFalse(app(McsResearch::class)->subjects()->contains('id', $this->admin->id));
    }

    public function test_hq_page_lists_themes_queue_and_only_hq_can_add_themes(): void
    {
        $this->reply('apps_saas', 'Got an app idea?', 'MCS builds apps for any industry.');
        app(McsResearch::class)->generate($this->principal);
        $this->actingAs($this->admin)->get('/admin/mcs')->assertInertia(fn (AssertableInertia $page) => $page->has('angles', 4)->has('queue', 1));
        $this->actingAs($this->admin)->post('/admin/mcs/angles', ['name' => 'Property listings', 'description' => 'Listings for agencies'])->assertSessionHasErrors('description');
        $this->actingAs($this->admin)->post('/admin/mcs/angles', ['name' => 'Online shops', 'description' => 'Online stores for a side business'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('mcs_angles', ['name' => 'Online shops', 'mode' => 'review']);
        $this->actingAs($this->principal)->post('/admin/mcs/angles', ['name' => 'X', 'description' => 'Y'])->assertForbidden();
    }
}
