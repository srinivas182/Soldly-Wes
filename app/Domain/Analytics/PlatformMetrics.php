<?php

namespace App\Domain\Analytics;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Billing\BillingMetrics;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Gst;
use App\Domain\Listing\Enums\ListingStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 15A.1: the daily snapshot behind Admin → Revenue and growth. Days are Sydney days. Money is
 * HQ's own (orders paid to Soldly's Stripe account, not agency storefront sales), without GST.
 */
class PlatformMetrics
{
    public const TIMEZONE = 'Australia/Sydney';

    /** Membership roles that count as agents (people who sell): principals and agents. */
    private const AGENT_ROLES = [AgencyRole::Principal->value, AgencyRole::Agent->value];

    public function __construct(private readonly BillingMetrics $billing) {}

    /**
     * Writes (or rewrites) one day. With $withNow, the "now" figures are stored too: only right for
     * the day that has just ended, so the nightly run passes true and history passes false.
     */
    public function snapshot(CarbonImmutable $day, bool $withNow): void
    {
        $day = $day->setTimezone(self::TIMEZONE)->startOfDay();
        $row = ['from_history' => ! $withNow, ...$this->flows($day)];
        if ($withNow) {
            $row = [...$row, ...$this->now()];
        }
        DB::table('platform_metrics')->updateOrInsert(['day' => $day->toDateString()], [...$row, 'updated_at' => now(), 'created_at' => now()]);
    }

    /**
     * Today so far (what happened, not MRR or active people), for the current month on Revenue and growth: the
     * nightly snapshot only covers yesterday, so a sale today showed up tomorrow (20 Dec 2026).
     *
     * @return array<string, int|string|bool>
     */
    public function today(): array
    {
        $day = CarbonImmutable::now(self::TIMEZONE)->startOfDay();

        // What happened today only; MRR and active people stay as the nightly snapshot recorded them.
        return ['day' => $day->toDateString(), ...$this->flows($day)];
    }

    /** Fills days with no row yet, going back $months (what happened each day only). Returns days added. */
    public function backfill(int $months): int
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $have = DB::table('platform_metrics')->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->flip();
        $added = 0;
        for ($day = $today->subMonthsNoOverflow($months); $day->lessThan($today); $day = $day->addDay()) {
            if (! $have->has($day->toDateString())) {
                $this->snapshot($day, withNow: false);
                $added++;
            }
        }

        return $added;
    }

    /** @return array<string, int> */
    private function flows(CarbonImmutable $day): array
    {
        $from = $day->utc();
        $to = $day->addDay()->utc();
        $between = fn (string $table, string $column) => DB::table($table)->where($column, '>=', $from)->where($column, '<', $to);
        $settled = [OrderStatus::Paid->value, OrderStatus::PartlyRefunded->value, OrderStatus::Refunded->value];
        $revenue = fn (OrderKind $kind): int => (int) $between('orders', 'paid_at')->whereNull('stripe_account')
            ->where('kind', $kind->value)->whereIn('status', $settled)->sum(DB::raw('total_cents - gst_cents'));
        // AI credit packs go on the agency's subscription invoice (Sprint 39): counted when that invoice is
        // paid, taken out of the subscription figure so nothing is counted twice.
        $aiGross = (int) DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNull('orders.stripe_account')->where('orders.kind', OrderKind::Subscription->value)->whereIn('orders.status', $settled)
            ->where('orders.paid_at', '>=', $from)->where('orders.paid_at', '<', $to)
            ->where('order_items.description', 'like', '%AI credits:%')->sum('order_items.total_cents');
        $ai = $aiGross - Gst::includedIn($aiGross, (bool) config('soldly.legal.gst_registered'));

        return [
            'new_agencies' => $between('agencies', 'created_at')->whereNull('deleted_at')->count(),
            'new_agents' => $between('agency_user', 'created_at')->whereIn('role', self::AGENT_ROLES)->count(),
            // A seller counts on the day of their first listing.
            'new_sellers' => DB::table('listings as l')->whereNotNull('l.seller_id')->where('l.created_at', '>=', $from)->where('l.created_at', '<', $to)
                ->whereNotExists(fn ($q) => $q->from('listings as earlier')->whereColumn('earlier.seller_id', 'l.seller_id')->where('earlier.created_at', '<', $from))
                ->distinct()->count('l.seller_id'),
            'new_listings' => $between('listings', 'listed_at')->whereNull('deleted_at')->count(),
            'sold' => $between('listings', 'sold_at')->whereNull('deleted_at')->count(),
            'withdrawn' => $between('listings', 'withdrawn_at')->whereNull('deleted_at')->count(),
            'enquiries' => $between('enquiries', 'created_at')->count(),
            'offers' => $between('offers', 'created_at')->count(),
            'subscriptions_cents' => max(0, $revenue(OrderKind::Subscription) - $ai),
            'packages_cents' => $revenue(OrderKind::SellerPackage),
            'website_work_cents' => $revenue(OrderKind::WebsiteWork),
            'ai_credits_cents' => $ai,
            'refunds_cents' => (int) DB::table('refunds')->join('orders', 'orders.id', '=', 'refunds.order_id')
                ->whereNull('orders.stripe_account')->where('refunds.status', 'succeeded')
                ->where('refunds.created_at', '>=', $from)->where('refunds.created_at', '<', $to)->sum('refunds.amount_cents'),
        ];
    }

    /** @return array<string, int> */
    private function now(): array
    {
        $since = now()->subDays(30);
        $billing = $this->billing->summary();
        $members = fn () => DB::table('agency_user')->where('agency_user.status', 'active')->whereIn('agency_user.role', self::AGENT_ROLES);

        return [
            'mrr_cents' => (int) $billing['mrr_cents'],
            'paying_agencies' => (int) $billing['paying'],
            'trialing_agencies' => (int) $billing['trialing'],
            'agencies' => DB::table('agency_subscriptions')->whereIn('status', [SubscriptionStatus::Trialing->value, SubscriptionStatus::Active->value, SubscriptionStatus::PastDue->value, SubscriptionStatus::Paused->value])->distinct()->count('agency_id'),
            'agents' => $members()->distinct()->count('user_id'),
            'active_agencies' => $members()->join('users', 'users.id', '=', 'agency_user.user_id')->where('users.last_login_at', '>=', $since)->distinct()->count('agency_user.agency_id'),
            'active_agents' => $members()->join('users', 'users.id', '=', 'agency_user.user_id')->where('users.last_login_at', '>=', $since)->distinct()->count('agency_user.user_id'),
            'live_listings' => DB::table('listings')->whereNull('deleted_at')->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])->count(),
        ];
    }
}
