<?php

namespace App\Domain\Sale;

use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Compliance\Models\ComplianceItem;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Settings\Settings;
use Illuminate\Support\Facades\DB;

/**
 * What the seller will actually receive: the price, less agent commission and marketing (agency
 * listings), conveyancing, the mortgage payout, the state's discharge fee and the lender's fee,
 * plus or minus rates and water adjustments. Warns when no clearance certificate is recorded,
 * because 15% would be kept back until the seller's tax return. An estimate, never advice.
 *
 * @phpstan-type Inputs array{commission_percent: float, marketing_cents: int, conveyancing_cents: int, mortgage_cents: int, discharge_cents: int|null, lender_fee_cents: int, adjustments_cents: int}
 */
class NetProceeds
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * The seller's saved inputs, filled with defaults.
     *
     * @return Inputs
     */
    public function inputs(Listing $listing): array
    {
        $saved = (array) json_decode((string) DB::table('proceeds_estimates')->where('listing_id', $listing->id)->value('inputs'), true);
        $state = strtoupper((string) $listing->state);
        $discharge = ((array) $this->settings->get('proceeds.discharge_fee_cents', config('proceeds.discharge_fee_cents')))[$state] ?? null;

        return [
            'commission_percent' => (float) ($saved['commission_percent'] ?? 0),
            'marketing_cents' => (int) ($saved['marketing_cents'] ?? 0),
            'conveyancing_cents' => (int) ($saved['conveyancing_cents'] ?? $this->settings->get('proceeds.conveyancing_cents', config('proceeds.conveyancing_cents'))),
            'mortgage_cents' => (int) ($saved['mortgage_cents'] ?? 0),
            'discharge_cents' => array_key_exists('discharge_cents', $saved) ? ($saved['discharge_cents'] === null ? null : (int) $saved['discharge_cents']) : ($discharge === null ? null : (int) $discharge),
            'lender_fee_cents' => (int) ($saved['lender_fee_cents'] ?? 0),
            'adjustments_cents' => (int) ($saved['adjustments_cents'] ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $inputs
     */
    public function save(Listing $listing, array $inputs): void
    {
        DB::table('proceeds_estimates')->updateOrInsert(['listing_id' => $listing->id], ['inputs' => json_encode($inputs), 'updated_at' => now(), 'created_at' => now()]);
    }

    /**
     * The breakdown for a price in cents.
     *
     * @param  Inputs|null  $inputs
     * @return array{price_cents: int, lines: list<array{label: string, cents: int}>, net_cents: int, paid_to_soldly_cents: int, withholding_cents: int|null, discharge_unknown: bool}
     */
    public function calculate(Listing $listing, int $priceCents, ?array $inputs = null): array
    {
        $in = $inputs ?? $this->inputs($listing);
        $agency = $listing->seller_id === null && $listing->agency_id !== null;
        $lines = [];
        if ($agency && $in['commission_percent'] > 0) {
            $lines[] = ['label' => 'Agent commission ('.rtrim(rtrim(number_format($in['commission_percent'], 2), '0'), '.').'%)', 'cents' => -(int) round($priceCents * $in['commission_percent'] / 100)];
        }
        if ($in['marketing_cents'] > 0) {
            $lines[] = ['label' => 'Marketing', 'cents' => -(int) $in['marketing_cents']];
        }
        $lines[] = ['label' => 'Conveyancing', 'cents' => -(int) $in['conveyancing_cents']];
        if ($in['mortgage_cents'] > 0) {
            $lines[] = ['label' => 'Mortgage paid out', 'cents' => -(int) $in['mortgage_cents']];
            if ($in['discharge_cents'] !== null) {
                $lines[] = ['label' => 'Registering the mortgage discharge', 'cents' => -(int) $in['discharge_cents']];
            }
            if ($in['lender_fee_cents'] > 0) {
                $lines[] = ['label' => 'Lender\'s discharge fee', 'cents' => -(int) $in['lender_fee_cents']];
            }
        }
        if ($in['adjustments_cents'] !== 0) {
            $lines[] = ['label' => 'Rates and water adjustments', 'cents' => (int) $in['adjustments_cents']];
        }
        $net = $priceCents + (int) array_sum(array_column($lines, 'cents'));
        $clearance = ComplianceItem::query()->where('listing_id', $listing->id)->where('rule', 'clearance_certificate')->value('status') === 'done';

        return [
            'price_cents' => $priceCents,
            'lines' => $lines,
            'net_cents' => $net,
            'paid_to_soldly_cents' => $listing->seller_id !== null ? (int) DB::table('orders')->where('listing_id', $listing->id)
                ->whereIn('status', [OrderStatus::Paid->value, OrderStatus::PartlyRefunded->value])->sum(DB::raw('total_cents - refunded_cents')) : 0,
            'withholding_cents' => $clearance ? null : (int) round($priceCents * (float) config('proceeds.withholding_rate', 0.15)),
            'discharge_unknown' => $in['mortgage_cents'] > 0 && $in['discharge_cents'] === null,
        ];
    }

    /** The price to start from: the sale, else the asking price. */
    public function startingPrice(Listing $listing): ?int
    {
        $sale = app(Sales::class)->latest($listing);
        if ($sale !== null && $sale->status !== 'fell_through') {
            return $sale->price_cents;
        }
        $asking = $listing->price_min !== null ? ($listing->price_max !== null ? intdiv($listing->price_min + $listing->price_max, 2) : $listing->price_min) : null;

        return $asking === null ? null : $asking * 100;
    }
}
