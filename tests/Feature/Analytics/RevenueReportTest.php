<?php

namespace Tests\Feature\Analytics;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Analytics\RevenueReport;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 15A.2: Admin → Revenue and growth. */
class RevenueReportTest extends TestCase
{
    use RefreshDatabase;

    private function metric(string $day, array $values): void
    {
        DB::table('platform_metrics')->insert(['day' => $day, 'created_at' => now(), 'updated_at' => now(), ...$values]);
    }

    public function test_months_add_up_from_the_snapshot_and_now_figures_are_never_guessed(): void
    {
        config(['soldly.legal.gst_registered' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00', 'Australia/Sydney'));
        $this->metric('2026-11-03', ['from_history' => true, 'packages_cents' => 100000, 'new_agencies' => 2]);
        $this->metric('2026-11-25', ['from_history' => true, 'subscriptions_cents' => 20000, 'refunds_cents' => 11000]);
        $this->metric('2026-12-17', ['from_history' => false, 'ai_credits_cents' => 4900, 'mrr_cents' => 150000, 'paying_agencies' => 9, 'active_agents' => 30]);
        $this->metric('2026-12-18', ['from_history' => false, 'mrr_cents' => 160000, 'paying_agencies' => 10]);

        $rows = app(RevenueReport::class)->monthly(3);
        $this->assertSame(['2026-10', '2026-11', '2026-12'], array_column($rows, 'month'));
        [, $nov, $dec] = $rows;
        $this->assertSame(10000, $nov['refunds_cents']); // $110 refunded = $100 without GST
        $this->assertSame(110000, $nov['net_cents']);
        $this->assertSame(2, $nov['new_agencies']);
        $this->assertNull($nov['mrr_cents']); // no nightly snapshot yet: not guessed
        $this->assertSame(160000, $dec['mrr_cents']); // the month's latest
        $this->assertSame(30, $dec['active_agents']);
        $this->assertSame('2026-12-17', app(RevenueReport::class)->nowFiguresSince());
    }

    /** A sale today shows this month straight away, not after the nightly snapshot (Wes demo guide, 20 Dec 2026). */
    public function test_the_current_month_includes_today_so_far(): void
    {
        config(['soldly.legal.gst_registered' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00', 'Australia/Sydney'));
        $this->metric('2026-12-18', ['from_history' => false, 'packages_cents' => 50000, 'mrr_cents' => 160000]);
        Order::query()->create([
            'public_id' => Str::lower((string) Str::ulid()), 'kind' => OrderKind::SellerPackage, 'status' => OrderStatus::Paid,
            'buyer_name' => 'D', 'buyer_email' => 'd@example.com', 'subtotal_cents' => 76450, 'discount_cents' => 5000, 'total_cents' => 71450, 'gst_cents' => 6495, 'paid_at' => now(),
        ]);

        $dec = app(RevenueReport::class)->monthly(1)[0];
        $this->assertSame(50000 + 64955, $dec['packages_cents']); // yesterday's snapshot plus today's sale without GST
        $this->assertSame(160000, $dec['mrr_cents']); // still the snapshot's
        $this->assertSame(0, DB::table('platform_metrics')->where('day', '2026-12-20')->count()); // nothing stored
    }

    public function test_breakdowns_use_the_latest_plan_and_leave_out_agency_sales_and_ai_packs(): void
    {
        config(['soldly.legal.gst_registered' => true]);
        $agency = Agency::factory()->create(['licence_state' => 'VIC']);
        $planId = DB::table('agency_plans')->value('id') ?? DB::table('agency_plans')->insertGetId(['slug' => 'pro', 'name' => 'Pro', 'summary' => 'Pro', 'features' => '[]', 'monthly_price_cents' => 14900, 'yearly_price_cents' => 149000, 'created_at' => now(), 'updated_at' => now()]);
        $planName = DB::table('agency_plans')->where('id', $planId)->value('name');
        $order = Order::query()->create([
            'public_id' => Str::lower((string) Str::ulid()), 'kind' => OrderKind::Subscription, 'status' => OrderStatus::Paid, 'agency_id' => $agency->id,
            'buyer_name' => 'A', 'buyer_email' => 'a@example.com', 'subtotal_cents' => 16390, 'discount_cents' => 0, 'total_cents' => 16390, 'gst_cents' => 1490, 'paid_at' => now(),
        ]);
        $order->items()->create(['description' => 'Plan', 'quantity' => 1, 'unit_price_cents' => 11000, 'total_cents' => 11000]);
        $order->items()->create(['description' => 'Soldly AI credits: 500 credits', 'quantity' => 1, 'unit_price_cents' => 5390, 'total_cents' => 5390]);
        DB::table('agency_subscriptions')->insert(['agency_id' => $agency->id, 'agency_plan_id' => $planId, 'interval' => 'month', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        $report = app(RevenueReport::class);
        $this->assertSame([['name' => $planName, 'cents' => 10000]], $report->byPlan(3));
        $this->assertSame([['name' => 'VIC', 'cents' => 14900]], $report->byState(3));
    }

    public function test_super_admins_see_the_page_and_download_safe_csv_and_others_cannot(): void
    {
        $this->metric(now('Australia/Sydney')->toDateString(), ['from_history' => false, 'packages_cents' => 5000]);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/admin/revenue?months=6')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/revenue')->where('months', 6)->has('monthly', 6));
        $this->get('/admin/revenue?months=99')->assertInertia(fn (AssertableInertia $page) => $page->where('months', 12)->has('monthly', 12));
        $csv = $this->get('/admin/revenue.csv?table=monthly&months=3')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
        $this->assertStringStartsWith('month,subscriptions_cents', (string) $csv);

        $this->assertSame("name,cents\n'=HYPERLINK(1),5\n", RevenueReport::csv([['name' => '=HYPERLINK(1)', 'cents' => 5]]));

        $agent = User::factory()->create();
        $agency = Agency::factory()->create();
        $agency->members()->attach($agent->id, ['role' => AgencyRole::Principal->value, 'status' => 'active']);
        $this->actingAs($agent)->get('/admin/revenue')->assertForbidden();
    }
}
