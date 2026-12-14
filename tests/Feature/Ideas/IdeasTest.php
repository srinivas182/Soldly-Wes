<?php

namespace Tests\Feature\Ideas;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ideas\Idea;
use App\Domain\Ideas\Ideas;
use App\Domain\Ideas\IdeaShipped;
use App\Domain\Ideas\IdeaStatusChanged;
use App\Domain\Ideas\Release;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 35.1: ideas, problems and What's new. */
class IdeasTest extends TestCase
{
    use RefreshDatabase;

    private User $principal;

    private User $otherAgent;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Storage::fake('local');
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->principal = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Principal)->create(['name' => 'Wes Principal']);
        $this->otherAgent = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Agent)->create();
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
    }

    private function share(User $user, string $area, array $data): Idea
    {
        $this->actingAs($user)->post("/{$area}/ideas", $data)->assertRedirect()->assertSessionHasNoErrors();

        return Idea::query()->latest('id')->firstOrFail();
    }

    public function test_an_idea_goes_on_the_board_for_every_agency_and_agent_with_the_senders_vote(): void
    {
        $idea = $this->share($this->principal, 'agency', ['kind' => 'idea', 'title' => 'Bulk text open home reminders', 'body' => 'Send every attendee a reminder the day before.']);
        $this->assertSame(['pro', 1], [$idea->audience, $idea->votes_count]);

        $this->actingAs($this->otherAgent)->get('/agent/ideas')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('ideas/index')->where('board.0.title', 'Bulk text open home reminders')
                ->where('board.0.by', null)->where('board.0.voted', false));

        $this->actingAs($this->otherAgent)->post("/agent/ideas/{$idea->id}/vote", ['on' => true])->assertRedirect();
        $this->assertSame(2, $idea->refresh()->votes_count);
        $this->assertTrue($idea->followers()->whereKey($this->otherAgent->id)->exists()); // voting follows
        $this->actingAs($this->otherAgent)->post("/agent/ideas/{$idea->id}/vote", ['on' => false]);
        $this->assertSame(1, $idea->refresh()->votes_count);

        // Private sellers have their own board.
        $this->assertSame([], app(Ideas::class)->similar('seller', 'open home reminders')->all());
    }

    public function test_similar_ideas_are_suggested_while_typing(): void
    {
        $this->share($this->principal, 'agency', ['kind' => 'idea', 'title' => 'Bulk text open home reminders', 'body' => 'Send every attendee a reminder.']);
        $this->actingAs($this->otherAgent)->getJson('/agent/ideas/similar?q='.urlencode('reminders for open home visitors'))
            ->assertOk()->assertJsonPath('0.title', 'Bulk text open home reminders');
        $this->actingAs($this->otherAgent)->getJson('/agent/ideas/similar?q=xero')->assertOk()->assertExactJson([]);
    }

    public function test_a_problem_carries_where_it_happened_but_no_personal_data_and_stays_off_the_board(): void
    {
        $problem = $this->share($this->principal, 'agency', [
            'kind' => 'problem', 'title' => 'Contacts page goes blank', 'body' => 'I clicked export and the page went blank.',
            'page' => 'https://soldsolo.com.au/agency/contacts?token=abc123secret', 'browser' => 'Mozilla/5.0 Safari', 'screen' => '1440x900',
            'error' => 'Failed for jane@example.com mobile 0412 345 678 key AbCdEfGhIjKlMnOpQrStUvWxYz',
            'screenshot' => UploadedFile::fake()->image('blank.png'),
        ]);
        $this->assertSame('/agency/contacts', $problem->page);
        $this->assertSame('Failed for [email] mobile [number] key [token]', $problem->context['error'] ?? null);
        $this->assertNotNull($problem->screenshot_path);

        $this->actingAs($this->otherAgent)->get('/agent/ideas')->assertInertia(fn (AssertableInertia $page) => $page->has('board', 0));
        $this->actingAs($this->principal)->get('/agency/ideas')->assertInertia(fn (AssertableInertia $page) => $page->where('mine.0.title', 'Contacts page goes blank'));
        $this->actingAs($this->otherAgent)->post("/agent/ideas/{$problem->id}/vote")->assertNotFound();

        $this->actingAs($this->admin)->get('/admin/ideas?kind=problem')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('ideas.0.page', '/agency/contacts')->where('ideas.0.has_screenshot', true));
        $this->actingAs($this->admin)->get("/admin/ideas/{$problem->id}/screenshot")->assertOk();
        $this->actingAs($this->principal)->get("/admin/ideas/{$problem->id}/screenshot")->assertForbidden();
    }

    public function test_security_problems_are_only_for_hq(): void
    {
        $this->share($this->principal, 'agency', ['kind' => 'security', 'title' => 'Another agency\'s listing showed', 'body' => 'I could see a listing that is not ours.']);
        $this->actingAs($this->otherAgent)->get('/agent/ideas')->assertInertia(fn (AssertableInertia $page) => $page->has('board', 0)->has('building', 0));
        $this->actingAs($this->admin)->get('/admin/ideas?kind=security')->assertInertia(fn (AssertableInertia $page) => $page->has('ideas', 1)->where('counts.security', 1));
    }

    public function test_hq_moves_ideas_on_and_followers_are_told(): void
    {
        $idea = $this->share($this->principal, 'agency', ['kind' => 'idea', 'title' => 'Vendor report by text', 'body' => 'Send the weekly vendor report by text too.']);
        $this->actingAs($this->otherAgent)->post("/agent/ideas/{$idea->id}/follow", ['on' => true]);

        $this->actingAs($this->admin)->put("/admin/ideas/{$idea->id}/status", ['status' => 'planned', 'note' => 'Coming in January.'])->assertRedirect();
        Notification::assertSentTo([$this->principal, $this->otherAgent], IdeaStatusChanged::class);
        $this->actingAs($this->otherAgent)->get('/agent/ideas')->assertInertia(fn (AssertableInertia $page) => $page->where('building.0.status_label', 'Planned'));

        $this->actingAs($this->admin)->put("/admin/ideas/{$idea->id}/status", ['status' => 'declined'])->assertSessionHasErrors('note');
        $this->actingAs($this->principal)->put("/admin/ideas/{$idea->id}/status", ['status' => 'planned'])->assertForbidden();
    }

    public function test_duplicates_are_suggested_and_merging_moves_votes_and_followers(): void
    {
        $a = $this->share($this->principal, 'agency', ['kind' => 'idea', 'title' => 'Open home reminder texts', 'body' => 'Reminder texts before open homes.']);
        $b = $this->share($this->otherAgent, 'agent', ['kind' => 'idea', 'title' => 'Reminder texts for open home', 'body' => 'Text open home reminders.']);
        $this->actingAs($this->admin)->get('/admin/ideas')->assertInertia(fn (AssertableInertia $page) => $page->has('suggestions', 1));

        $this->actingAs($this->admin)->post("/admin/ideas/{$b->id}/merge", ['into' => $a->id])->assertRedirect();
        $this->assertSame(2, $a->refresh()->votes_count);
        $this->assertTrue($a->followers()->whereKey($this->otherAgent->id)->exists());
        $this->assertSame(['merged', $a->id], [$b->refresh()->status, $b->merged_into_id]);
        Notification::assertSentTo($this->otherAgent, IdeaStatusChanged::class);
    }

    public function test_publishing_whats_new_ships_the_ideas_and_tells_everyone_who_asked(): void
    {
        $idea = $this->share($this->principal, 'agency', ['kind' => 'idea', 'title' => 'Vendor report by text', 'body' => 'Send the weekly vendor report by text too.']);
        $this->actingAs($this->otherAgent)->post("/agent/ideas/{$idea->id}/vote", ['on' => true]);

        $this->actingAs($this->admin)->post('/admin/releases', ['title' => 'Vendor reports by text', 'body' => 'Vendors can now get their weekly report by text.', 'audience' => 'pro', 'ideas' => [$idea->id]]);
        $release = Release::query()->sole();
        $this->actingAs($this->admin)->post("/admin/releases/{$release->id}/publish")->assertRedirect();

        $this->assertSame('shipped', $idea->refresh()->status);
        Notification::assertSentTo([$this->principal, $this->otherAgent], IdeaShipped::class);
        Notification::assertNotSentTo([$this->principal], IdeaStatusChanged::class);

        $this->actingAs($this->otherAgent)->get('/agent/ideas')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.whatsNew', 1));
        $this->actingAs($this->otherAgent)->get('/agent/whats-new')->assertInertia(fn (AssertableInertia $page) => $page->where('releases.0.title', 'Vendor reports by text')
            ->where('releases.0.new', true)->where('releases.0.ideas.0.title', 'Vendor report by text'));
        $this->actingAs($this->otherAgent)->get('/agent/ideas')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.whatsNew', 0));

        // A release for private sellers isn't shown to agents.
        Release::query()->forceCreate(['title' => 'For sellers', 'body' => 'x', 'audience' => 'seller', 'published_at' => now()->addMinute()]);
        $this->actingAs($this->otherAgent)->get('/agent/ideas')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.whatsNew', 0));
    }

    public function test_links_in_emails_go_to_the_persons_own_area(): void
    {
        $this->actingAs($this->principal)->get('/ideas')->assertRedirect('/agency/ideas');
        $this->actingAs($this->otherAgent)->get('/whats-new')->assertRedirect('/agent/whats-new');
    }
}
