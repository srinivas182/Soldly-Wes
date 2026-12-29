<?php

namespace App\Domain\Ai\Credits;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Ai\Credits\Notifications\AiCreditsRunningLow;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Soldly AI credits (Sprint 39.1, owner decisions 14 Dec 2026). Each agency has one balance for
 * the copilot, the website bot (one conversation = one credit) and the phone line. Each plan
 * includes credits every month (Sydney time), set by HQ; bought credits never expire and are
 * used after the included ones.
 */
class AiCredits
{
    public const SOURCES = ['copilot' => 'Ask {brand}', 'website_bot' => 'Website bot', 'phone' => 'AI phone line', 'academy_simulator' => 'Academy practice', 'academy_builder' => 'Academy course builder', 'photo_enhance' => 'AI photo enhancement'];

    /** Owner defaults; HQ changes them in Admin → Pricing → AI credits. */
    public const DEFAULT_INCLUDED = ['starter' => 300, 'pro' => 1000, 'network' => 3000, 'solo-start' => 100, 'solo-pro' => 300, 'solo-max' => 600];

    public const DEFAULT_PACK = ['credits' => 500, 'price_cents' => 4900];

    public function __construct(private readonly Settings $settings, private readonly StripeClient $stripe, private readonly AuditLogger $audit) {}

    public static function period(): string
    {
        return now('Australia/Sydney')->format('Y-m');
    }

    /** @return array<string, int> credits each plan includes a month */
    public function includedByPlan(): array
    {
        $set = (array) $this->settings->get('ai_credits.included', []);

        return array_map('intval', [...self::DEFAULT_INCLUDED, ...array_filter($set, 'is_numeric')]);
    }

    /** @return array{credits: int, price_cents: int} a top-up pack; the price is before GST */
    public function pack(): array
    {
        $set = (array) $this->settings->get('ai_credits.pack', []);

        return ['credits' => max(1, (int) ($set['credits'] ?? self::DEFAULT_PACK['credits'])), 'price_cents' => max(0, (int) ($set['price_cents'] ?? self::DEFAULT_PACK['price_cents']))];
    }

    public function included(int $agencyId): int
    {
        $slug = AgencySubscription::query()->where('agency_id', $agencyId)->with('plan')->first()?->plan->slug ?? 'starter';
        $all = $this->includedByPlan();

        return $all[$slug] ?? $all['starter'] ?? 0;
    }

    public function usedIncluded(int $agencyId): int
    {
        return (int) DB::table('agency_ai_credits')->where('agency_id', $agencyId)->where('kind', 'use')->where('from_included', true)->where('period', self::period())->sum('credits');
    }

    /** Bought credits not used yet (they don't expire). */
    public function bought(int $agencyId): int
    {
        $in = (int) DB::table('agency_ai_credits')->where('agency_id', $agencyId)->where('kind', 'topup')->sum('credits');
        $out = (int) DB::table('agency_ai_credits')->where('agency_id', $agencyId)->where('kind', 'use')->where('from_included', false)->sum('credits');

        return max(0, $in - $out);
    }

    public function left(int $agencyId): int
    {
        return max(0, $this->included($agencyId) - $this->usedIncluded($agencyId)) + $this->bought($agencyId);
    }

    /** @return array{included: int, used: int, included_left: int, bought: int, left: int, percent_used: int} */
    public function summary(int $agencyId): array
    {
        $included = $this->included($agencyId);
        $usedIncluded = $this->usedIncluded($agencyId);
        $used = (int) DB::table('agency_ai_credits')->where('agency_id', $agencyId)->where('kind', 'use')->where('period', self::period())->sum('credits');
        $bought = $this->bought($agencyId);
        $pool = $included + $bought + ($used - $usedIncluded);

        return ['included' => $included, 'used' => $used, 'included_left' => max(0, $included - $usedIncluded), 'bought' => $bought,
            'left' => max(0, $included - $usedIncluded) + $bought, 'percent_used' => $pool > 0 ? (int) min(100, round($used * 100 / $pool)) : 100];
    }

    public function has(int $agencyId): bool
    {
        return $this->left($agencyId) > 0;
    }

    /**
     * Takes one credit (or more), from the month's included credits first, then bought ones.
     * Returns false when there are none left: callers fall back (the bot takes details instead).
     */
    public function spend(int $agencyId, string $source, ?int $userId = null, ?string $reference = null, int $credits = 1): bool
    {
        $taken = DB::transaction(function () use ($agencyId, $source, $userId, $reference, $credits): bool {
            Agency::query()->whereKey($agencyId)->lockForUpdate()->first(); // one spend at a time per agency
            $fromIncluded = $this->usedIncluded($agencyId) + $credits <= $this->included($agencyId);
            if (! $fromIncluded && $this->bought($agencyId) < $credits) {
                return false;
            }
            DB::table('agency_ai_credits')->insert(['agency_id' => $agencyId, 'kind' => 'use', 'credits' => $credits, 'from_included' => $fromIncluded,
                'source' => $source, 'user_id' => $userId, 'reference' => $reference, 'period' => self::period(), 'created_at' => now(), 'updated_at' => now()]);

            return true;
        });
        $this->alertIfLow($agencyId);

        return $taken;
    }

    /** @throws ValidationException when the agency has no credits left */
    public function ensure(int $agencyId, string $what = 'This', string $field = 'credits'): void
    {
        if (! $this->has($agencyId)) {
            throw ValidationException::withMessages([$field => "{$what} needs AI credits, and your agency has used this month’s. Your principal can top up on the AI credits page, or they renew on the 1st."]);
        }
    }

    /** Gives a credit back when the AI didn't answer (the request failed). */
    public function giveBack(int $agencyId, string $reference): void
    {
        DB::table('agency_ai_credits')->where('agency_id', $agencyId)->where('kind', 'use')->where('reference', $reference)->limit(1)->delete();
    }

    /** Adds a pack; the price plus GST goes on the agency's next Stripe invoice. */
    public function topUp(Agency $agency, User $by): int
    {
        if ($agency->stripe_customer_id === null) {
            throw ValidationException::withMessages(['topup' => 'Set up your '.Brand::name().' plan’s billing first.']);
        }
        $pack = $this->pack();
        $id = (int) DB::table('agency_ai_credits')->insertGetId(['agency_id' => $agency->id, 'kind' => 'topup', 'credits' => $pack['credits'], 'user_id' => $by->id,
            'period' => self::period(), 'price_cents' => $pack['price_cents'], 'created_at' => now(), 'updated_at' => now()]);
        try {
            $item = $this->stripe->post('/v1/invoiceitems', [
                'customer' => $agency->stripe_customer_id, 'amount' => Gst::add($pack['price_cents']), 'currency' => 'aud',
                'description' => Brand::name()." AI credits: {$pack['credits']} credits",
            ], idempotencyKey: "soldly-ai-credits-{$id}");
        } catch (Throwable $e) {
            DB::table('agency_ai_credits')->where('id', $id)->delete(); // not charged, so not given
            report($e);
            throw ValidationException::withMessages(['topup' => 'The top-up couldn’t be added to your invoice. Try again shortly.']);
        }
        DB::table('agency_ai_credits')->where('id', $id)->update(['stripe_invoice_item' => (string) ($item['id'] ?? '')]);
        $this->audit->log('ai_credits.topup', $agency, [], ['credits' => $pack['credits'], 'price_cents' => $pack['price_cents']], $by);

        return $pack['credits'];
    }

    /**
     * HQ's view this month (Sprint 39.4): credits used by source, the agencies using most, packs sold.
     *
     * @return array{period: string, by_source: array<string, int>, top: list<array{agency: string, used: int, left: int}>, packs: int, pack_revenue_cents: int, out: int}
     */
    public function report(): array
    {
        $period = self::period();
        $uses = DB::table('agency_ai_credits')->where('kind', 'use')->where('period', $period);
        $bySource = (clone $uses)->selectRaw('source, sum(credits) as n')->groupBy('source')->pluck('n', 'source');
        $top = (clone $uses)->selectRaw('agency_id, sum(credits) as n')->groupBy('agency_id')->orderByDesc('n')->limit(10)->pluck('n', 'agency_id');
        $names = Agency::query()->whereIn('id', $top->keys())->pluck('name', 'id');
        $packs = DB::table('agency_ai_credits')->where('kind', 'topup')->where('period', $period)->whereNotNull('price_cents');

        return [
            'period' => $period,
            'by_source' => collect(self::SOURCES)->map(fn (string $label, string $key) => (int) ($bySource[$key] ?? 0))->all(),
            'top' => array_values($top->map(fn ($n, $id) => ['agency' => (string) ($names[$id] ?? 'Closed agency'), 'used' => (int) $n, 'left' => $this->left((int) $id)])->all()),
            'packs' => (clone $packs)->count(),
            'pack_revenue_cents' => (int) (clone $packs)->sum('price_cents'),
            'out' => DB::table('agency_ai_credits')->where('kind', 'alert')->where('source', '100')->where('period', $period)->count(),
        ];
    }

    /** Emails the principals once a month at 80% used, and again when none are left. */
    private function alertIfLow(int $agencyId): void
    {
        $s = $this->summary($agencyId);
        $level = $s['left'] === 0 ? 100 : ($s['percent_used'] >= 80 ? 80 : null);
        if ($level === null || DB::table('agency_ai_credits')->where('agency_id', $agencyId)->where('kind', 'alert')->where('source', (string) $level)->where('period', self::period())->exists()) {
            return;
        }
        DB::table('agency_ai_credits')->insert(['agency_id' => $agencyId, 'kind' => 'alert', 'credits' => 0, 'source' => (string) $level, 'period' => self::period(), 'created_at' => now(), 'updated_at' => now()]);
        $agency = Agency::query()->find($agencyId);
        if ($agency !== null) {
            Notification::send($agency->principals(), new AiCreditsRunningLow($level, $s['left']));
        }
    }
}
