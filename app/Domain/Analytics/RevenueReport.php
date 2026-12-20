<?php

namespace App\Domain\Analytics;

use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Gst;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 15A.2: Admin → Revenue and growth, from the daily snapshot (15A.1) plus subscriptions for
 * trial conversion and churn. Money is HQ's own, without GST. Months are Sydney months.
 */
class RevenueReport
{
    public const MONTHS = [3, 6, 12];

    private const SETTLED = [OrderStatus::Paid->value, OrderStatus::PartlyRefunded->value, OrderStatus::Refunded->value];

    /**
     * One row per month, oldest first.
     *
     * @return list<array<string, int|string|float|null>>
     */
    public function monthly(int $months): array
    {
        $rows = [];
        foreach ($this->monthStarts($months) as $start) {
            $end = $start->addMonth();
            $days = DB::table('platform_metrics')->where('day', '>=', $start->toDateString())->where('day', '<', $end->toDateString())->orderBy('day')->get();
            // The current month includes today so far (worked out now; the nightly snapshot has up to yesterday).
            if ($start->isSameMonth(CarbonImmutable::now(PlatformMetrics::TIMEZONE)) && ! $days->contains('day', ($today = app(PlatformMetrics::class)->today())['day'])) {
                $days->push((object) $today);
            }
            $sum = fn (string $column): int => (int) $days->sum($column);
            $last = fn (string $column): ?int => ($v = $days->whereNotNull($column)->last()?->{$column}) === null ? null : (int) $v;
            $refunds = $sum('refunds_cents');
            $refundsEx = $refunds - Gst::includedIn($refunds, (bool) config('soldly.legal.gst_registered'));
            $revenue = $sum('subscriptions_cents') + $sum('packages_cents') + $sum('website_work_cents') + $sum('ai_credits_cents');

            $rows[] = [
                'month' => $start->format('Y-m'),
                'subscriptions_cents' => $sum('subscriptions_cents'),
                'packages_cents' => $sum('packages_cents'),
                'website_work_cents' => $sum('website_work_cents'),
                'ai_credits_cents' => $sum('ai_credits_cents'),
                'refunds_cents' => $refundsEx,
                'net_cents' => $revenue - $refundsEx,
                'mrr_cents' => $last('mrr_cents'),
                'paying_agencies' => $last('paying_agencies'),
                'active_agencies' => $last('active_agencies'),
                'active_agents' => $last('active_agents'),
                'new_agencies' => $sum('new_agencies'),
                'new_agents' => $sum('new_agents'),
                'new_sellers' => $sum('new_sellers'),
                'new_listings' => $sum('new_listings'),
                'sold' => $sum('sold'),
                'withdrawn' => $sum('withdrawn'),
                'enquiries' => $sum('enquiries'),
                'offers' => $sum('offers'),
                ...$this->trialsAndChurn($start->utc(), $end->utc()),
            ];
        }

        return $rows;
    }

    /** @return list<array{name: string, cents: int}> subscription revenue by plan, AI credit packs left out */
    public function byPlan(int $months): array
    {
        [$from, $to] = $this->range($months);
        $rows = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            // The agency's latest subscription (an agency can have older, ended ones).
            ->leftJoinSub(DB::table('agency_subscriptions')->groupBy('agency_id')->selectRaw('agency_id, max(id) as id'), 'latest', 'latest.agency_id', '=', 'orders.agency_id')
            ->leftJoin('agency_subscriptions', 'agency_subscriptions.id', '=', 'latest.id')
            ->leftJoin('agency_plans', 'agency_plans.id', '=', 'agency_subscriptions.agency_plan_id')
            ->whereNull('orders.stripe_account')->where('orders.kind', OrderKind::Subscription->value)->whereIn('orders.status', self::SETTLED)
            ->where('orders.paid_at', '>=', $from)->where('orders.paid_at', '<', $to)
            ->where('order_items.description', 'not like', '%AI credits:%')
            ->groupBy('agency_plans.name')->selectRaw('agency_plans.name as name, sum(order_items.total_cents) as cents')->get();

        return $this->exGst($rows, 'No plan');
    }

    /** @return list<array{name: string, cents: int}> seller package revenue by package */
    public function byPackage(int $months): array
    {
        [$from, $to] = $this->range($months);
        $rows = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('seller_packages', 'seller_packages.id', '=', 'order_items.seller_package_id')
            ->whereNull('orders.stripe_account')->where('orders.kind', OrderKind::SellerPackage->value)->whereIn('orders.status', self::SETTLED)
            ->where('orders.paid_at', '>=', $from)->where('orders.paid_at', '<', $to)
            ->groupBy('seller_packages.name')->selectRaw('seller_packages.name as name, sum(order_items.total_cents) as cents')->get();

        return $this->exGst($rows, 'Other items');
    }

    /** @return list<array{name: string, cents: int}> by state: packages by the home's state, subscriptions by the agency's licence state */
    public function byState(int $months): array
    {
        [$from, $to] = $this->range($months);
        $base = fn () => DB::table('orders')->whereNull('orders.stripe_account')->whereIn('orders.status', self::SETTLED)
            ->where('orders.paid_at', '>=', $from)->where('orders.paid_at', '<', $to);
        $packages = $base()->where('orders.kind', OrderKind::SellerPackage->value)->leftJoin('listings', 'listings.id', '=', 'orders.listing_id')
            ->groupBy('listings.state')->selectRaw('listings.state as name, sum(orders.total_cents) as cents')->get();
        $subscriptions = $base()->where('orders.kind', OrderKind::Subscription->value)->leftJoin('agencies', 'agencies.id', '=', 'orders.agency_id')
            ->groupBy('agencies.licence_state')->selectRaw('agencies.licence_state as name, sum(orders.total_cents) as cents')->get();

        return $this->exGst($packages->concat($subscriptions), 'State not known');
    }

    /**
     * Sprint 15A.3: how the marketplace is moving over the period.
     *
     * @return array{sold: int, median_days_to_sell: int|null, enquiries_per_listing: float|null, offers_per_sale: float|null}
     */
    public function marketplace(int $months): array
    {
        [$from, $to] = $this->range($months);
        $days = DB::table('listings')->whereNull('deleted_at')->whereNotNull('listed_at')->where('sold_at', '>=', $from)->where('sold_at', '<', $to)
            ->selectRaw('extract(epoch from (sold_at - listed_at)) / 86400 as d')->pluck('d')->map(fn ($d) => (float) $d)->sort()->values();
        $median = $days->isEmpty() ? null : (int) round($days->count() % 2 === 1
            ? $days[intdiv($days->count(), 2)]
            : ($days[$days->count() / 2 - 1] + $days[$days->count() / 2]) / 2);
        $listed = DB::table('listings')->whereNull('deleted_at')->where('listed_at', '>=', $from)->where('listed_at', '<', $to)->count();
        $enquiries = DB::table('enquiries')->where('created_at', '>=', $from)->where('created_at', '<', $to)->count();
        $offers = DB::table('offers')->where('created_at', '>=', $from)->where('created_at', '<', $to)->count();

        return [
            'sold' => $days->count(),
            'median_days_to_sell' => $median,
            'enquiries_per_listing' => $listed === 0 ? null : round($enquiries / $listed, 1),
            'offers_per_sale' => $days->isEmpty() ? null : round($offers / $days->count(), 1),
        ];
    }

    /**
     * Sprint 15A.3: the ten agencies with the most listings in the period, with their sales and what
     * they paid HQ (plans, websites and AI packs, without GST).
     *
     * @return list<array{agency: string, listed: int, sold: int, paid_cents: int}>
     */
    public function topAgencies(int $months): array
    {
        [$from, $to] = $this->range($months);
        $listed = DB::table('listings')->whereNull('deleted_at')->whereNotNull('agency_id')->where('listed_at', '>=', $from)->where('listed_at', '<', $to)
            ->groupBy('agency_id')->selectRaw('agency_id, count(*) as n')->orderByDesc('n')->limit(10)->pluck('n', 'agency_id');
        if ($listed->isEmpty()) {
            return [];
        }
        $ids = $listed->keys()->all();
        $sold = DB::table('listings')->whereNull('deleted_at')->whereIn('agency_id', $ids)->where('sold_at', '>=', $from)->where('sold_at', '<', $to)
            ->groupBy('agency_id')->selectRaw('agency_id, count(*) as n')->pluck('n', 'agency_id');
        $paid = DB::table('orders')->whereNull('stripe_account')->whereIn('agency_id', $ids)->whereIn('kind', [OrderKind::Subscription->value, OrderKind::WebsiteWork->value])
            ->whereIn('status', self::SETTLED)->where('paid_at', '>=', $from)->where('paid_at', '<', $to)
            ->groupBy('agency_id')->selectRaw('agency_id, sum(total_cents - gst_cents) as c')->pluck('c', 'agency_id');
        $names = DB::table('agencies')->whereIn('id', $ids)->pluck('name', 'id');

        return array_values($listed->map(fn ($n, $id) => [
            'agency' => (string) ($names[$id] ?? 'Agency '.$id),
            'listed' => (int) $n,
            'sold' => (int) ($sold[$id] ?? 0),
            'paid_cents' => (int) ($paid[$id] ?? 0),
        ])->all());
    }

    /** @return list<string> e.g. "2026-12" */
    public function availableMonths(): array
    {
        return array_map(fn (CarbonImmutable $m) => $m->format('Y-m'), $this->monthStarts(12));
    }

    /** The first day with "now" figures (the nightly snapshot started), shown so trends are read correctly. */
    public function nowFiguresSince(): ?string
    {
        $day = DB::table('platform_metrics')->where('from_history', false)->min('day');

        return $day === null ? null : substr((string) $day, 0, 10);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $headings  used when there are no rows
     */
    public static function csv(array $rows, array $headings = []): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        // An empty period still gets its column headings, so the file never opens blank (tester report, 19 Dec 2026).
        $columns = $rows !== [] ? array_keys($rows[0]) : $headings;
        if ($columns !== []) {
            fputcsv($out, $columns);
        }
        foreach ($rows as $row) {
            fputcsv($out, array_map(fn ($v) => self::safe($v), array_values($row)));
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    private static function safe(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($value) ? "'".$value : $value;
    }

    /** @return array{trials_ended: int, trial_conversion: float|null, churned: int, churn: float|null} */
    private function trialsAndChurn(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $ended = DB::table('agency_subscriptions')->where('trial_ends_at', '>=', $from)->where('trial_ends_at', '<', $to);
        $trials = (clone $ended)->count();
        $converted = (clone $ended)->whereNotNull('converted_at')->count();
        $payingAtStart = DB::table('agency_subscriptions')->whereNotNull('converted_at')->where('converted_at', '<', $from)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from))->count();
        $churned = DB::table('agency_subscriptions')->whereNotNull('converted_at')->where('ended_at', '>=', $from)->where('ended_at', '<', $to)->count();

        return [
            'trials_ended' => $trials,
            'trial_conversion' => $trials === 0 ? null : round($converted / $trials, 3),
            'churned' => $churned,
            'churn' => $payingAtStart === 0 ? null : round($churned / $payingAtStart, 3),
        ];
    }

    /** @return list<CarbonImmutable> Sydney month starts, oldest first, ending with this month */
    private function monthStarts(int $months): array
    {
        $this0 = CarbonImmutable::now(PlatformMetrics::TIMEZONE)->startOfMonth();

        return array_map(fn (int $i) => $this0->subMonthsNoOverflow($months - 1 - $i), range(0, $months - 1));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} UTC bounds of the last $months Sydney months */
    private function range(int $months): array
    {
        $starts = $this->monthStarts($months);

        return [$starts[0]->utc(), $starts[count($starts) - 1]->addMonth()->utc()];
    }

    /**
     * @param  iterable<\stdClass>  $rows
     * @return list<array{name: string, cents: int}>
     */
    private function exGst(iterable $rows, string $unknown): array
    {
        $registered = (bool) config('soldly.legal.gst_registered');
        $by = [];
        foreach ($rows as $row) {
            $name = (string) ($row->name ?? '') !== '' ? (string) $row->name : $unknown;
            $gross = (int) $row->cents;
            $by[$name] = ($by[$name] ?? 0) + $gross - Gst::includedIn($gross, $registered);
        }
        arsort($by);

        return array_map(fn (string|int $name, int $cents) => ['name' => (string) $name, 'cents' => $cents], array_keys($by), array_values($by));
    }
}
