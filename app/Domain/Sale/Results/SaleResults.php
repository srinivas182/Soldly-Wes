<?php

namespace App\Domain\Sale\Results;

use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Sale\Models\Sale;
use App\Domain\Shared\Settings\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Published results (Sprint 17.2), worked out only from sales recorded in Soldly over the last
 * 12 months: Soldly's own (private sales) or one agency's. Nothing is shown below the minimum
 * number of sales, and every figure says how many sales it's based on.
 */
class SaleResults
{
    public const MONTHS = 12;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return array{ready: bool, needed: int, count: int, from: string, to: string, median_days: int|null, days_count: int, price_vs_guide: float|null, guide_count: int,
     *     on_time: int|null, on_time_count: int, expected_days: int, saved_total_cents: int|null, saved_median_cents: int|null, saved_count: int,
     *     rating: float|null, reviews: int, commission_rate: float}
     */
    public function for(?int $agencyId): array
    {
        return Cache::remember('results:'.($agencyId ?? 'soldly'), now()->addHour(), fn (): array => $this->compute($agencyId));
    }

    public function forget(?int $agencyId): void
    {
        Cache::forget('results:'.($agencyId ?? 'soldly'));
    }

    /**
     * Sales that count: unconditional or settled in the period, for sale (not rentals).
     *
     * @return Collection<int, Sale>
     */
    public function sales(?int $agencyId): Collection
    {
        return Sale::query()->with('listing')
            ->whereIn('status', ['unconditional', 'settled'])
            ->where('unconditional_at', '>=', now()->subMonths(self::MONTHS))
            ->when($agencyId === null, fn ($q) => $q->whereNull('agency_id')->whereHas('listing', fn ($l) => $l->withoutGlobalScopes()->whereNotNull('seller_id')))
            ->when($agencyId !== null, fn ($q) => $q->where('agency_id', $agencyId))
            ->get()
            ->filter(fn (Sale $s) => $s->listing !== null && $s->listing->listing_type !== ListingType::Rental)
            ->values();
    }

    /** @return array<string, mixed> */
    private function compute(?int $agencyId): array
    {
        $sales = $this->sales($agencyId);
        $min = (int) $this->settings->get('results.min_sales', 5);
        $expected = (int) $this->settings->get('results.expected_days', 60);
        $rate = $this->settings->float('results.commission_rate') ?: 0.022;
        $marketing = (int) $this->settings->get('results.marketing_cents', 400000);

        $days = $sales->map(fn (Sale $s) => $s->listing?->listed_at !== null && $s->unconditional_at !== null ? max(0, (int) $s->listing->listed_at->diffInDays($s->unconditional_at)) : null)->filter(fn ($d) => $d !== null)->values();
        $guide = $sales->map(function (Sale $s): ?float {
            $l = $s->listing;
            if ($l === null || $l->first_price_min === null || $l->first_price_min <= 0) {
                return null;
            }
            $mid = ($l->first_price_min + ($l->first_price_max ?? $l->first_price_min)) / 2;

            return $s->price_cents / 100 / $mid * 100;
        })->filter(fn ($p) => $p !== null)->values();

        $saved = collect();
        if ($agencyId === null) {
            $paid = Order::query()->whereIn('listing_id', $sales->pluck('listing_id'))->whereIn('status', [OrderStatus::Paid, OrderStatus::PartlyRefunded])
                ->selectRaw('listing_id, SUM(total_cents - refunded_cents) as paid')->groupBy('listing_id')->pluck('paid', 'listing_id');
            $saved = $sales->map(fn (Sale $s) => max(0, (int) round($s->price_cents * $rate) + $marketing - (int) ($paid[$s->listing_id] ?? 0)))->values();
        }
        $reviews = SaleReview::query()->where('status', 'live')->when($agencyId === null, fn ($q) => $q->whereNull('agency_id'), fn ($q) => $q->where('agency_id', $agencyId));
        $count = (clone $reviews)->count();
        $oldest = $sales->min('unconditional_at');

        return [
            'ready' => $sales->count() >= $min,
            'needed' => $min,
            'count' => $sales->count(),
            'from' => ($oldest instanceof Carbon ? $oldest : now()->subMonths(self::MONTHS))->toDateString(),
            'to' => now()->toDateString(),
            'median_days' => $days->isNotEmpty() ? (int) round($this->median($days)) : null,
            'days_count' => $days->count(),
            'price_vs_guide' => $guide->count() >= $min ? round($this->median($guide), 1) : null,
            'guide_count' => $guide->count(),
            'on_time' => $days->isNotEmpty() ? (int) round($days->filter(fn (int $d) => $d <= $expected)->count() / $days->count() * 100) : null,
            'on_time_count' => $days->count(),
            'expected_days' => $expected,
            'saved_total_cents' => $saved->isNotEmpty() ? (int) $saved->sum() : null,
            'saved_median_cents' => $saved->isNotEmpty() ? (int) round($this->median($saved)) : null,
            'saved_count' => $saved->count(),
            'rating' => $count > 0 ? round((float) (clone $reviews)->avg('rating'), 1) : null,
            'reviews' => $count,
            'commission_rate' => $rate,
        ];
    }

    /** @param  Collection<int, int|float>  $values */
    private function median(Collection $values): float
    {
        $sorted = $values->sort()->values();
        $n = $sorted->count();

        return $n % 2 === 1 ? (float) $sorted[intdiv($n, 2)] : ((float) $sorted[$n / 2 - 1] + (float) $sorted[$n / 2]) / 2;
    }
}
