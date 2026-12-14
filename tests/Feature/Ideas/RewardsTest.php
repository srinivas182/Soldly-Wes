<?php

namespace Tests\Feature\Ideas;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ideas\Idea;
use App\Domain\Ideas\RewardEarned;
use App\Domain\Ideas\Rewards;
use App\Domain\Site\SiteBuilder;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 35.2: AI credits, shout-outs and founding contributors. */
class RewardsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->agency = Agency::factory()->create(['name' => 'Bay Realty', 'status' => AgencyStatus::Active, 'licence_number' => '12345']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Wes Principal']);
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
    }

    private function idea(string $kind = 'idea', string $title = 'Vendor report by text'): Idea
    {
        $this->actingAs($this->principal)->post('/agency/ideas', ['kind' => $kind, 'title' => $title, 'body' => 'Please make this happen for us.']);

        return Idea::query()->latest('id')->firstOrFail();
    }

    private function rewards(): Rewards
    {
        return app(Rewards::class);
    }

    public function test_an_idea_that_ships_earns_credits_once_the_badge_and_an_ask_to_thank_publicly(): void
    {
        $idea = $this->idea();
        $this->actingAs($this->admin)->post('/admin/releases', ['title' => 'Vendor reports by text', 'body' => 'Now live.', 'audience' => 'pro', 'ideas' => [$idea->id]]);
        $this->actingAs($this->admin)->post('/admin/releases/'.DB::table('releases')->value('id').'/publish');
        $this->actingAs($this->admin)->put("/admin/ideas/{$idea->id}/status", ['status' => 'shipped']); // again: no second reward

        $this->assertSame(50, $this->rewards()->balance($this->principal));
        $this->assertNotNull($this->principal->refresh()->founding_contributor_at);
        Notification::assertSentToTimes($this->principal, RewardEarned::class, 1);
        $idea->refresh();
        $this->assertSame('asked', $idea->shoutout);
        $this->assertStringContainsString('Thank you, Wes from Bay Realty', (string) $idea->shoutout_post);

        $this->actingAs($this->principal)->get('/agency/ideas')->assertInertia(fn (AssertableInertia $page) => $page->where('credits.balance', 50)
            ->where('credits.founding', true)->where('mine.0.shoutout', 'asked')->where('credits.history.0.reason', 'idea_shipped'));

        // Nothing is posted without a yes; with it, HQ gets the post.
        $this->actingAs($this->admin)->get('/admin/rewards')->assertInertia(fn (AssertableInertia $page) => $page->has('posts', 0));
        $this->actingAs($this->principal)->post("/agency/ideas/{$idea->id}/shoutout", ['yes' => true])->assertRedirect();
        $this->actingAs($this->admin)->get('/admin/rewards')->assertInertia(fn (AssertableInertia $page) => $page->where('posts.0.id', $idea->id));
        $this->actingAs($this->principal)->get('/agency/whats-new')->assertInertia(fn (AssertableInertia $page) => $page->where('wall.0.name', 'Wes'));
        $this->actingAs($this->admin)->post("/admin/rewards/posts/{$idea->id}")->assertRedirect();
        $this->assertNotNull($idea->refresh()->shoutout_posted_at);
    }

    public function test_confirmed_problems_and_security_reports_earn_credits_within_the_monthly_cap(): void
    {
        $this->rewards()->saveRules(['monthly_cap' => 105], $this->admin);
        $problem = $this->idea('problem', 'Export button does nothing');
        $this->actingAs($this->admin)->put("/admin/ideas/{$problem->id}/status", ['status' => 'confirmed']);
        $this->assertSame(10, $this->rewards()->balance($this->principal));

        $security = $this->idea('security', 'Another agency listing showed');
        $this->actingAs($this->admin)->put("/admin/ideas/{$security->id}/status", ['status' => 'confirmed']);
        $this->assertSame(105, $this->rewards()->balance($this->principal)); // capped: 95 of the 100

        $this->actingAs($this->principal)->put("/admin/ideas/{$problem->id}/status", ['status' => 'fixed'])->assertForbidden();
    }

    public function test_hq_sets_the_rules_and_gives_credits_by_hand(): void
    {
        $this->actingAs($this->admin)->put('/admin/rewards/rules', ['idea_shipped' => 80, 'problem_confirmed' => 15, 'security_confirmed' => 200, 'monthly_cap' => 500, 'credit_months' => 6, 'founding_until' => '2027-06-30'])
            ->assertSessionHasNoErrors();
        $this->assertSame(80, $this->rewards()->rules()['idea_shipped']);

        $this->actingAs($this->admin)->post('/admin/rewards/give', ['email' => $this->principal->email, 'amount' => 40, 'note' => 'Thanks for referring Harbour Realty'])->assertSessionHasNoErrors();
        $this->assertSame(40, $this->rewards()->balance($this->principal));
        $this->actingAs($this->admin)->post('/admin/rewards/give', ['email' => 'nobody@example.com', 'amount' => 40, 'note' => 'x x x'])->assertSessionHasErrors('email');

        $support = User::factory()->support()->withTwoFactor()->create();
        $this->actingAs($support)->get('/admin/rewards')->assertOk();
        $this->actingAs($support)->post('/admin/rewards/give', ['email' => $this->principal->email, 'amount' => 40, 'note' => 'Sneaky'])->assertForbidden();
    }

    public function test_credits_expire_after_twelve_months_and_the_history_says_so(): void
    {
        $this->rewards()->give($this->principal, 30, 'hq_grant', 'Welcome', $this->admin);
        $this->travel(13)->months();
        $this->artisan('soldly:credits:expire')->assertSuccessful();
        $this->assertSame(0, $this->rewards()->balance($this->principal));
        $this->assertSame(['expired', -30], [$this->rewards()->history($this->principal)[0]['reason'], $this->rewards()->history($this->principal)[0]['amount']]);
    }

    public function test_credits_pay_for_website_ai_beyond_the_monthly_allowance(): void
    {
        config(['ai.site_monthly_limit' => 1]);
        $ai = (new FakeAiClient)->push('{"text": "One."}')->push('{"text": "Two."}')->push('{"text": "Three."}');
        $this->app->instance(AiClient::class, $ai);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $storefront = Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Bay Realty', 'slug' => 'bay']);
        $page = app(SiteBuilder::class)->create(SiteBuilder::forStorefront($storefront), 'Our story', 'our-story', $this->principal);
        $rewrite = fn () => $this->actingAs($this->principal)->postJson("/agency/website-builder/pages/{$page->id}/ai/rewrite", ['text' => 'A sentence about us.', 'how' => 'plainer', 'max' => 120]);

        $rewrite()->assertOk(); // the allowance
        $rewrite()->assertStatus(422);
        $this->rewards()->give($this->principal, 1, 'hq_grant', 'Try it', $this->admin);
        $rewrite()->assertOk(); // paid with a credit
        $this->assertSame(0, $this->rewards()->balance($this->principal));
        $this->assertSame('ai_use', $this->rewards()->history($this->principal)[0]['reason']);
        $rewrite()->assertStatus(422);
    }
}
