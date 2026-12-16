<?php

namespace Tests\Feature\Analytics;

use App\Console\Commands\MetricsMonthlySummary;
use App\Domain\Agency\Models\Agency;
use App\Domain\Analytics\Notifications\MonthlySummary;
use App\Domain\Analytics\RevenueReport;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Sprint 15A.3: marketplace figures, top agencies and the monthly summary email. */
class MarketplaceAndSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_median_days_to_sell_and_the_top_agencies(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00', 'Australia/Sydney'));
        $geelong = Agency::factory()->create(['name' => 'Real Estate Geelong']);
        $other = Agency::factory()->create(['name' => 'Bay Agents']);
        foreach ([10, 20, 40] as $days) {
            Listing::factory()->for($geelong)->create(['status' => ListingStatus::Sold, 'listed_at' => now()->subDays($days + 5), 'sold_at' => now()->subDays(5)]);
        }
        Listing::factory()->for($other)->create(['status' => ListingStatus::Active, 'listed_at' => now()->subDays(2)]);

        $report = app(RevenueReport::class);
        $market = $report->marketplace(3);
        $this->assertSame(3, $market['sold']);
        $this->assertSame(20, $market['median_days_to_sell']);
        $this->assertSame(0.0, $market['offers_per_sale']); // no offers recorded

        $top = $report->topAgencies(3);
        $this->assertSame(['Real Estate Geelong', 'Bay Agents'], array_column($top, 'agency'));
        $this->assertSame([3, 3], [$top[0]['listed'], $top[0]['sold']]);
    }

    public function test_super_admins_get_last_month_against_the_month_before_unless_switched_off(): void
    {
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2027-01-01 07:30', 'Australia/Sydney'));
        DB::table('platform_metrics')->insert([
            ['day' => '2026-11-10', 'from_history' => true, 'packages_cents' => 100000, 'new_agencies' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['day' => '2026-12-10', 'from_history' => false, 'packages_cents' => 150000, 'new_agencies' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $admin = User::factory()->superAdmin()->create();
        User::factory()->create(); // not an admin

        $this->artisan('soldly:metrics:monthly-summary')->assertSuccessful();
        Notification::assertSentTo($admin, MonthlySummary::class, function (MonthlySummary $n) use ($admin) {
            $mail = $n->toMail($admin);
            $text = implode("\n", $mail->introLines);

            return $n->last['month'] === '2026-12' && str_contains((string) $mail->subject, 'December 2026: $1,500 net revenue')
                && str_contains($text, 'Seller packages: $1,500 (up $500)') && str_contains($text, 'New agencies: 2 (same as the month before)')
                && str_contains($text, 'Monthly recurring revenue at month end: not recorded (no earlier figure)');
        });
        Notification::assertCount(1);

        app(Settings::class)->set(MetricsMonthlySummary::SETTING, false);
        $this->artisan('soldly:metrics:monthly-summary')->expectsOutputToContain('switched off')->assertSuccessful();
        Notification::assertCount(1);
    }

    public function test_the_switch_is_for_super_admins(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->from('/admin/revenue')->put('/admin/revenue/summary', ['on' => false])->assertRedirect('/admin/revenue');
        $this->assertFalse((bool) app(Settings::class)->get(MetricsMonthlySummary::SETTING, true));
        $this->assertDatabaseHas('audit_logs', ['event' => 'analytics.monthly_summary']);

        $this->actingAs(User::factory()->create())->put('/admin/revenue/summary', ['on' => true])->assertForbidden();
    }
}
