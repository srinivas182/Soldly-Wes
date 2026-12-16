<?php

namespace Tests\Feature\Analytics;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Analytics\PlatformMetrics;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Sprint 15A.1: the daily snapshot behind Revenue and growth. */
class PlatformMetricsTest extends TestCase
{
    use RefreshDatabase;

    private function order(OrderKind $kind, int $total, int $gst, CarbonImmutable $paidAt, array $over = []): Order
    {
        return Order::query()->create([...[
            'public_id' => Str::lower((string) Str::ulid()), 'kind' => $kind, 'status' => OrderStatus::Paid, 'buyer_name' => 'A', 'buyer_email' => 'a@example.com',
            'subtotal_cents' => $total, 'discount_cents' => 0, 'total_cents' => $total, 'gst_cents' => $gst, 'paid_at' => $paidAt,
        ], ...$over]);
    }

    public function test_a_day_counts_what_happened_and_money_without_gst_or_agency_sales(): void
    {
        config(['soldly.legal.gst_registered' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00', 'Australia/Sydney'));
        $day = CarbonImmutable::parse('2026-12-16 12:00', 'Australia/Sydney');

        $agency = Agency::factory()->create(['created_at' => $day]);
        $agent = User::factory()->create(['last_login_at' => now()]);
        $agency->members()->attach($agent->id, ['role' => AgencyRole::Agent->value, 'status' => 'active']);
        DB::table('agency_user')->where('user_id', $agent->id)->update(['created_at' => $day]); // joined on the day
        $seller = User::factory()->create();
        $listing = Listing::factory()->for($agency)->create(['seller_id' => $seller->id, 'status' => ListingStatus::Active, 'listed_at' => $day, 'created_at' => $day]);
        Listing::factory()->for($agency)->create(['seller_id' => $seller->id, 'status' => ListingStatus::Sold, 'sold_at' => $day, 'created_at' => $day->subMonth()]);
        Enquiry::factory()->create(['agency_id' => $agency->id, 'listing_id' => $listing->id, 'created_at' => $day]);

        // A subscription invoice with an AI credit pack on it: $110 plan + $53.90 pack, GST inside.
        $sub = $this->order(OrderKind::Subscription, 16390, 1490, $day);
        $sub->items()->create(['description' => 'Soldly AI credits: 500 credits', 'quantity' => 1, 'unit_price_cents' => 5390, 'total_cents' => 5390]);
        $this->order(OrderKind::SellerPackage, 110000, 10000, $day);
        $this->order(OrderKind::SellerPackage, 55000, 5000, $day, ['stripe_account' => 'acct_agency']); // the agency's own sale
        $this->order(OrderKind::SellerPackage, 22000, 2000, $day->subDay()); // another day

        app(PlatformMetrics::class)->snapshot($day, withNow: true);
        $row = DB::table('platform_metrics')->where('day', '2026-12-16')->first();

        $this->assertFalse((bool) $row->from_history);
        $this->assertSame(1, (int) $row->new_agencies);
        $this->assertSame(1, (int) $row->new_agents);
        $this->assertSame(0, (int) $row->new_sellers); // their first listing was a month earlier
        $this->assertSame(1, (int) $row->new_listings);
        $this->assertSame(1, (int) $row->sold);
        $this->assertSame(1, (int) $row->enquiries);
        $this->assertSame(100000, (int) $row->packages_cents);
        $this->assertSame(4900, (int) $row->ai_credits_cents);
        $this->assertSame(10000, (int) $row->subscriptions_cents); // 14900 ex GST less the 4900 pack
        $this->assertSame(1, (int) $row->live_listings);
        $this->assertSame(1, (int) $row->agents);
        $this->assertSame(1, (int) $row->active_agents);
    }

    public function test_the_first_run_fills_history_without_guessing_now_figures_and_does_not_repeat(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-17 01:00', 'Australia/Sydney'));
        $this->order(OrderKind::SellerPackage, 11000, 1000, CarbonImmutable::parse('2026-11-20 10:00', 'Australia/Sydney'));

        $this->artisan('soldly:metrics:snapshot --backfill=1')->expectsOutputToContain('Recorded 2026-12-16')->assertSuccessful();
        $days = DB::table('platform_metrics')->count();
        $this->assertGreaterThanOrEqual(30, $days);
        $old = DB::table('platform_metrics')->where('day', '2026-11-20')->first();
        $this->assertTrue((bool) $old->from_history);
        $this->assertNull($old->mrr_cents);
        $this->assertSame(10000, (int) $old->packages_cents);
        $this->assertNotNull(DB::table('platform_metrics')->where('day', '2026-12-16')->value('mrr_cents'));

        $this->artisan('soldly:metrics:snapshot --backfill=1')->expectsOutputToContain('Filled 0 past day(s)')->assertSuccessful();
        $this->assertSame($days, DB::table('platform_metrics')->count());
    }
}
