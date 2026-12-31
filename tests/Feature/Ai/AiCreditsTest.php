<?php

namespace Tests\Feature\Ai;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Ai\Credits\Notifications\AiCreditsRunningLow;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 39.1: one AI credits balance per agency; included credits renew, bought ones don't expire. */
class AiCreditsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private AiCredits $credits;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'services.stripe.secret' => 'sk_test']);
        Notification::fake();
        $this->seed(AgencyPlanSeeder::class);
        $this->agency = Agency::factory()->create(['stripe_customer_id' => 'cus_1']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        app(AgencyBilling::class)->startTrial($this->agency, AgencyPlan::query()->where('slug', 'pro')->firstOrFail(), BillingInterval::Month);
        $this->credits = app(AiCredits::class);
    }

    public function test_plans_include_the_owners_credits_and_hq_can_change_them(): void
    {
        $this->assertSame(['starter' => 300, 'pro' => 1000, 'network' => 3000, 'solo-start' => 100, 'solo-pro' => 300, 'solo-max' => 600], $this->credits->includedByPlan());
        $this->assertSame(1000, $this->credits->left($this->agency->id));

        app(Settings::class)->set('ai_credits.included', ['pro' => 1200]);
        $this->assertSame(1200, $this->credits->included($this->agency->id));
    }

    public function test_included_credits_are_used_first_and_renew_each_month_while_bought_ones_stay(): void
    {
        app(Settings::class)->set('ai_credits.included', ['pro' => 2]);
        Http::fake(['api.stripe.com/v1/invoiceitems' => Http::response(['id' => 'ii_1'])]);
        $this->assertSame(500, $this->credits->topUp($this->agency, $this->principal));
        Http::assertSent(fn (HttpRequest $r) => (int) $r['amount'] === 5390 && $r['customer'] === 'cus_1'); // $49 + GST

        $this->assertTrue($this->credits->spend($this->agency->id, 'website_bot'));
        $this->assertTrue($this->credits->spend($this->agency->id, 'website_bot'));
        $this->assertTrue($this->credits->spend($this->agency->id, 'copilot', $this->principal->id));
        $this->assertSame(['included' => 2, 'used' => 3, 'included_left' => 0, 'bought' => 499, 'left' => 499, 'percent_used' => 1], $this->credits->summary($this->agency->id));

        Carbon::setTestNow(now('Australia/Sydney')->addMonthNoOverflow()->startOfMonth()->addDays(2)); // next month in Sydney, where credits renew (failed in the first hours of a month)
        $this->assertSame(2 + 499, $this->credits->left($this->agency->id));
        Carbon::setTestNow();
    }

    public function test_with_none_left_spending_is_refused_and_the_principal_is_told_once(): void
    {
        app(Settings::class)->set('ai_credits.included', ['pro' => 1]);

        $this->assertTrue($this->credits->spend($this->agency->id, 'website_bot'));
        $this->assertFalse($this->credits->spend($this->agency->id, 'website_bot'));
        $this->assertFalse($this->credits->spend($this->agency->id, 'website_bot'));

        Notification::assertSentToTimes($this->principal, AiCreditsRunningLow::class, 1);
    }

    public function test_the_principal_sees_and_tops_up_and_hq_sets_the_amounts(): void
    {
        $this->credits->spend($this->agency->id, 'copilot', $this->principal->id);
        $this->actingAs($this->principal)->get('/agency/ai-credits')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/ai-credits')
            ->where('summary.left', 999)
            ->where('bySource.0.label', 'Ask SoldSolo')->where('bySource.0.used', 1)
            ->where('pack.credits', 500)->where('pack.price_cents', 4900)->where('pack.gst_cents', 490));

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/admin/pricing/ai-credits', ['included' => ['starter' => 350, 'pro' => 1100, 'network' => 3300, 'ghost' => 9], 'pack_credits' => 1000, 'pack_price' => '89'])
            ->assertSessionHas('status', 'ai-credits-saved');
        $this->assertSame(['starter' => 350, 'pro' => 1100, 'network' => 3300, 'solo-start' => 100, 'solo-pro' => 300, 'solo-max' => 600], $this->credits->includedByPlan());
        $this->assertSame(['credits' => 1000, 'price_cents' => 8900], $this->credits->pack());
    }

    public function test_plans_show_their_credits_and_hq_sees_this_months_use(): void
    {
        $this->credits->spend($this->agency->id, 'website_bot');
        $this->credits->spend($this->agency->id, 'copilot', $this->principal->id);

        $this->get('/pricing')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans', fn ($plans) => collect($plans)->firstWhere('slug', 'pro')['ai_credits'] === 1000));
        $report = $this->credits->report();
        $this->assertSame(['copilot' => 1, 'website_bot' => 1, 'phone' => 0, 'academy_simulator' => 0, 'academy_builder' => 0, 'photo_enhance' => 0], $report['by_source']);
        $this->assertSame([['agency' => $this->agency->name, 'used' => 2, 'left' => 998]], $report['top']);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/pricing')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('aiCredits.report.by_source.website_bot', 1));
    }
}
