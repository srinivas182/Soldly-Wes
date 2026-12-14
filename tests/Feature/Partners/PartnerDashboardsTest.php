<?php

namespace Tests\Feature\Partners;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Partners\Models\Partner;
use App\Domain\Partners\Partners;
use App\Domain\Partners\PartnerSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 40.4: HQ's partner management and leaderboard, the principal's team board, outside partners. */
class PartnerDashboardsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $sam;

    private User $jo;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $this->jo = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Jo Agent']);
        $partners = app(Partners::class);
        $sam = $partners->forAgent($this->sam, $this->agency->id);
        $partners->forAgent($this->jo, $this->agency->id);
        foreach (['a@x.test', 'b@x.test'] as $email) {
            $partners->lead($sam, 'demo', 'Lead', $email);
        }
        DB::table('partner_clicks')->insert(['partner_id' => $sam->id, 'visitor' => 'v1', 'day' => now()->toDateString(), 'created_at' => now()]);
    }

    public function test_hq_sees_the_funnel_leaderboard_and_filters_and_can_pause_a_partner(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $hq = fn () => $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        $hq()->get('/admin/partners')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('funnel.clicks', 1)->where('funnel.leads', 2)
            ->where('leaderboard.0.name', 'Sam Agent (Harbour Realty)')->has('leaderboard', 1)
            ->where('agencies.0.name', 'Harbour Realty'));
        $hq()->get('/admin/partners?kind=agent&q=Jo%20Agent')->assertInertia(fn (AssertableInertia $page) => $page->has('list', 1)->where('list.0.name', 'Jo Agent (Harbour Realty)'));

        $jo = Partner::query()->where('user_id', $this->jo->id)->sole();
        $hq()->put("/admin/partners/{$jo->id}", ['rate_percent' => 30, 'status' => 'paused'])->assertSessionHasNoErrors();
        $this->assertSame(30.0, $jo->refresh()->rate_percent);
        $this->assertNull(app(Partners::class)->byCode($jo->code)); // paused links don't attribute
    }

    public function test_the_principal_sees_their_agents_board_and_agents_only_if_hq_allows(): void
    {
        $this->actingAs($this->principal)->get('/agency/partner')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('leaderboard.0.name', 'Sam Agent (Harbour Realty)')->where('leaderboard.0.leads', 2));
        $this->actingAs($this->sam)->get('/agent/partner')->assertInertia(fn (AssertableInertia $page) => $page->missing('leaderboard'));

        app(PartnerSettings::class)->save(['agent_leaderboard' => true]);
        $this->actingAs($this->sam)->get('/agent/partner')->assertInertia(fn (AssertableInertia $page) => $page->has('leaderboard', 2));
    }

    public function test_anyone_can_join_as_an_outside_partner_and_gets_their_own_area(): void
    {
        $this->get('/partners')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('platform/partners')->where('rate', 20));
        $this->post('/partners/sign-up', ['name' => 'Olive Outsider', 'email' => 'olive@x.test', 'password' => 'a-long-Passw0rd!', 'password_confirmation' => 'a-long-Passw0rd!'])
            ->assertSessionHasErrors('terms');
        $this->post('/partners/sign-up', ['name' => 'Olive Outsider', 'email' => 'olive@x.test', 'password' => 'a-long-Passw0rd!', 'password_confirmation' => 'a-long-Passw0rd!', 'terms' => true])
            ->assertRedirect('/partner');

        $olive = User::query()->where('email', 'olive@x.test')->sole();
        $olive->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($olive)->get('/partner')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('partners/dashboard')->where('area', 'partner')->where('partner.kind', 'partner')->where('canManage', true));
        $this->actingAs($olive)->put('/partner/payout-details', ['abn' => '51 824 753 556', 'gst_registered' => false])->assertSessionHasNoErrors();

        // Someone signed in (an agent) can join too; their outside link is separate from their agent link.
        $this->actingAs($this->jo)->post('/partners/join', ['terms' => true])->assertRedirect('/partner');
        $this->assertSame(1, Partner::query()->where('kind', 'partner')->where('user_id', $this->jo->id)->count());
    }
}
