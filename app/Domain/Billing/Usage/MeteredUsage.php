<?php

namespace App\Domain\Billing\Usage;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Settings\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Something counted per listing owner each month (buyer ID checks, documents sent for signing):
 * agencies have a monthly allowance by plan and pay per use beyond it, billed to their next Stripe
 * invoice; private sales are covered by their package. Kept in message_usage with its own channel,
 * like SMS and WhatsApp.
 */
abstract class MeteredUsage
{
    /** The message_usage channel. */
    abstract protected function channel(): string;

    /** The settings key holding "allowance" (by plan) and "overage_cents". */
    abstract protected function settingsKey(): string;

    /** What the Stripe invoice line says, for $over uses beyond $allowance in $period. */
    abstract protected function invoiceText(int $allowance, int $over, string $period): string;

    abstract protected function defaultPriceCents(): int;

    /** Used in Stripe idempotency keys: "id-checks", "esign". */
    abstract protected function slug(): string;

    public function __construct(protected readonly Settings $settings, protected readonly StripeClient $stripe) {}

    public function record(Listing $listing): void
    {
        $private = $listing->seller_id !== null;
        $key = [
            'agency_id' => $private ? null : $listing->agency_id,
            'owner_user_id' => $private ? $listing->seller_id : null,
            'listing_id' => $private ? $listing->id : null,
            'period' => now()->setTimezone('Australia/Sydney')->format('Y-m'),
            'channel' => $this->channel(),
        ];
        DB::transaction(function () use ($key): void {
            $row = DB::table('message_usage')->where($key)->lockForUpdate()->first();
            if ($row === null) {
                DB::table('message_usage')->insert($key + ['messages' => 1, 'segments' => 1, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('message_usage')->where('id', $row->id)->update(['messages' => DB::raw('messages + 1'), 'segments' => DB::raw('segments + 1'), 'updated_at' => now()]);
            }
        });
    }

    public function allowance(Agency $agency): int
    {
        $slug = AgencySubscription::query()->where('agency_id', $agency->id)->with('plan')->first()?->plan->slug ?? 'starter';

        return (int) (((array) $this->settings->get($this->settingsKey().'.allowance', []))[$slug] ?? 0);
    }

    /**
     * @return array{period: string, allowance: int, used: int, over: int, price_cents: int}
     */
    public function summary(Agency $agency, ?string $period = null): array
    {
        $period ??= now()->setTimezone('Australia/Sydney')->format('Y-m');
        $used = (int) DB::table('message_usage')->where('agency_id', $agency->id)->whereNull('owner_user_id')->where('period', $period)->where('channel', $this->channel())->sum('segments');
        $allowance = $this->allowance($agency);

        return ['period' => $period, 'allowance' => $allowance, 'used' => $used, 'over' => max(0, $used - $allowance), 'price_cents' => (int) $this->settings->get($this->settingsKey().'.overage_cents', $this->defaultPriceCents())];
    }

    /** Adds last month's use beyond the allowance to each agency's next Stripe invoice. */
    public function bill(string $period): int
    {
        $billed = 0;
        $rows = DB::table('message_usage')->whereNull('owner_user_id')->whereNotNull('agency_id')->where('period', $period)->where('channel', $this->channel())->whereNull('stripe_invoice_item')->get();
        foreach ($rows as $row) {
            $agency = Agency::query()->whereKey($row->agency_id)->first();
            if ($agency === null || $agency->stripe_customer_id === null) {
                continue;
            }
            $summary = $this->summary($agency, $period);
            if ($summary['over'] === 0) {
                DB::table('message_usage')->where('id', $row->id)->update(['stripe_invoice_item' => 'none', 'updated_at' => now()]);

                continue;
            }
            $item = $this->stripe->post('/v1/invoiceitems', [
                'customer' => $agency->stripe_customer_id,
                'amount' => $summary['over'] * $summary['price_cents'],
                'currency' => 'aud',
                'description' => $this->invoiceText($summary['allowance'], $summary['over'], $period),
            ], idempotencyKey: 'soldly-'.$this->slug()."-{$agency->id}-{$period}");
            DB::table('message_usage')->where('id', $row->id)->update(['stripe_invoice_item' => (string) $item['id'], 'billed_segments' => $summary['over'], 'updated_at' => now()]);
            $billed++;
        }

        return $billed;
    }
}
