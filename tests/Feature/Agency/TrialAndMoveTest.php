<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Move\AgencyMoves;
use App\Domain\Agency\Notifications\TrialEndingSoon;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 34.4: moving in one click from sign-up, within the trial HQ sets. */
class TrialAndMoveTest extends BillingTestCase
{
    private Agency $agency;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AgencyPlanSeeder::class);
        Notification::fake();
        $this->agency = Agency::factory()->create(['legal_name' => 'Bay Realty Pty Ltd']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        app(AgencyBilling::class)->startTrial($this->agency, AgencyPlan::query()->where('slug', 'pro')->firstOrFail(), BillingInterval::Month);
        $this->agency->refresh();
    }

    private function subscription(): AgencySubscription
    {
        return AgencySubscription::query()->where('agency_id', $this->agency->id)->sole();
    }

    public function test_sign_up_asks_where_the_agency_is_coming_from_and_goes_straight_to_bringing_its_data(): void
    {
        $this->actingAs($this->principal)->get('http://localhost/agency/setup')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('moving.answered', false)->has('moving.sources', 6));

        $this->actingAs($this->principal)->post('http://localhost/agency/setup/move', ['source' => 'eagle', 'next' => 'import'])
            ->assertRedirect('/agency/move/import?from=eagle');
        $this->assertSame('eagle', app(AgencyMoves::class)->for($this->agency)?->source);
        $this->assertNotNull($this->agency->refresh()->move_question_answered_at);

        $this->actingAs($this->principal)->get('http://localhost/agency/move/import?from=eagle')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('from', 'eagle'));
        $this->actingAs($this->principal)->get('http://localhost/agency/setup')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('moving.answered', true));
    }

    public function test_an_agency_with_an_api_key_can_connect_instead_and_skipping_is_always_there(): void
    {
        $this->actingAs($this->principal)->post('http://localhost/agency/setup/move', ['source' => 'rex', 'next' => 'connect'])->assertRedirect('/agency/crm');
        // Mantis has no API we connect to, so it goes to bringing the data in.
        $this->actingAs($this->principal)->post('http://localhost/agency/setup/move', ['source' => 'mantis', 'next' => 'connect'])->assertRedirect('/agency/move/import?from=mantis');

        $other = Agency::factory()->create();
        $boss = User::factory()->memberOf($other, AgencyRole::Principal)->create();
        $this->actingAs($boss)->post('http://localhost/agency/setup/move', ['next' => 'skip'])->assertRedirect();
        $this->assertNull(app(AgencyMoves::class)->for($other));
        $this->assertNotNull($other->refresh()->move_question_answered_at);
    }

    public function test_the_move_page_shows_when_the_trial_runs_to(): void
    {
        $this->actingAs($this->principal)->get('http://localhost/agency/move')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('trial_ends_at', $this->subscription()->trial_ends_at?->toIso8601String()));
    }

    public function test_hq_extends_one_agencys_trial_with_a_reason_the_agency_sees(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $before = $this->subscription()->trial_ends_at;
        $this->subscription()->forceFill(['trial_reminders_sent' => [7]])->save();

        $this->actingAs($admin)->post("http://localhost/admin/agencies/{$this->agency->id}/trial", ['days' => 14, 'reason' => 'Waiting on the export from their old provider'])
            ->assertRedirect()->assertSessionHas('status');

        $subscription = $this->subscription();
        $this->assertSame($before?->copy()->addDays(14)->toIso8601String(), $subscription->trial_ends_at?->toIso8601String());
        $this->assertSame([], $subscription->trial_reminders_sent); // reminders count down again from the new date
        $this->assertSame('Waiting on the export from their old provider', $subscription->trial_extensions[0]['reason'] ?? null);
        $this->assertTrue(DB::table('audit_logs')->where('event', 'subscription.trial_extended')->exists());

        $this->actingAs($this->principal)->get('http://localhost/agency/billing')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('subscription.trial_extensions.0.days', 14)
                ->where('subscription.trial_extensions.0.reason', 'Waiting on the export from their old provider'));

        $this->actingAs($admin)->post("http://localhost/admin/agencies/{$this->agency->id}/trial", ['days' => 90, 'reason' => 'Too long'])->assertSessionHasErrors('days');
        $this->actingAs($admin)->post("http://localhost/admin/agencies/{$this->agency->id}/trial", ['days' => 5, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->principal)->post("http://localhost/admin/agencies/{$this->agency->id}/trial", ['days' => 5, 'reason' => 'Let me in'])->assertForbidden();
    }

    public function test_with_a_card_on_file_stripe_moves_the_first_charge_too(): void
    {
        config(['services.stripe.secret' => 'sk_test_x']);
        Http::fake(['api.stripe.com/v1/subscriptions/*' => Http::response(['id' => 'sub_1'])]);
        $this->subscription()->forceFill(['stripe_subscription_id' => 'sub_1'])->save();
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->post("http://localhost/admin/agencies/{$this->agency->id}/trial", ['days' => 10, 'reason' => 'Old provider is slow']);

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/v1/subscriptions/sub_1')
            && (int) ($r->data()['trial_end'] ?? 0) === $this->subscription()->trial_ends_at?->getTimestamp() && ($r->data()['proration_behavior'] ?? null) === 'none');
    }

    public function test_trial_reminders_say_how_far_the_move_has_got(): void
    {
        app(AgencyMoves::class)->save($this->agency, 'rex', null, null, $this->principal);
        $line = (new TrialEndingSoon($this->subscription(), 7))->moveLine();
        $this->assertNotNull($line);
        $this->assertStringContainsString('Your move from Rex: 1 of 6 steps done', $line);
        $this->assertStringContainsString('/agency/move', (string) $line);

        $this->assertStringContainsString('Your move from Rex', implode(' ', (new TrialEndingSoon($this->subscription(), 7))->toMail($this->principal)->introLines));

        $quiet = Agency::factory()->create();
        app(AgencyBilling::class)->startTrial($quiet, AgencyPlan::query()->where('slug', 'pro')->firstOrFail(), BillingInterval::Month);
        $this->assertNull((new TrialEndingSoon(AgencySubscription::query()->where('agency_id', $quiet->id)->sole(), 7))->moveLine());
    }
}
