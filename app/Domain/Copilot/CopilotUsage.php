<?php

namespace App\Domain\Copilot;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Copilot\Models\CopilotRequest;
use App\Domain\Copilot\Models\CopilotTopup;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The copilot's monthly allowance (Sprint 14.5, decision 4): each agent has their plan's allowance
 * (Starter 100, Pro 500, Network 1,500); after that they share any top-ups the agency bought for
 * the month. The morning brief and database searches don't count.
 */
class CopilotUsage
{
    public function __construct(private readonly StripeClient $stripe) {}

    public static function period(): string
    {
        return now('Australia/Sydney')->format('Y-m');
    }

    public function allowance(int $agencyId): int
    {
        $slug = AgencySubscription::query()->where('agency_id', $agencyId)->with('plan')->first()?->plan->slug ?? 'starter';

        return (int) (((array) config('copilot.allowance'))[$slug] ?? 100);
    }

    public function used(int $agencyId, int $userId): int
    {
        [$from] = $this->bounds();

        return CopilotRequest::query()->where('agency_id', $agencyId)->where('user_id', $userId)->where('counted', true)->where('status', '!=', 'failed')->where('created_at', '>=', $from)->count();
    }

    /** Top-up requests left this month for the whole agency. */
    public function topupLeft(int $agencyId): int
    {
        [$from] = $this->bounds();
        $bought = (int) CopilotTopup::query()->where('agency_id', $agencyId)->where('period', self::period())->sum('requests');
        if ($bought === 0) {
            return 0;
        }
        $allowance = $this->allowance($agencyId);
        $over = 0;
        foreach (CopilotRequest::query()->where('agency_id', $agencyId)->where('counted', true)->where('status', '!=', 'failed')->where('created_at', '>=', $from)
            ->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id') as $n) {
            $over += max(0, (int) $n - $allowance);
        }

        return max(0, $bought - $over);
    }

    /** @return array{allowance: int, used: int, left: int, topup_left: int} */
    public function summary(int $agencyId, int $userId): array
    {
        $allowance = $this->allowance($agencyId);
        $used = $this->used($agencyId, $userId);
        $topup = $this->topupLeft($agencyId);

        return ['allowance' => $allowance, 'used' => $used, 'left' => max(0, $allowance - $used) + $topup, 'topup_left' => $topup];
    }

    /** @throws ValidationException when the agent has used this month's allowance and top-ups */
    public function ensure(int $agencyId, User $user, string $feature): void
    {
        if (in_array($feature, ['brief', 'search'], true)) {
            return;
        }
        if ($this->used($agencyId, $user->id) >= $this->allowance($agencyId) && $this->topupLeft($agencyId) === 0) {
            throw ValidationException::withMessages(['copilot' => 'You’ve used this month’s copilot allowance. Your principal can add a top-up on the Copilot page, or it resets on the 1st.']);
        }
    }

    /** Adds a pack of requests for this month, charged on the agency's next Stripe invoice. */
    public function topUp(Agency $agency, User $by): CopilotTopup
    {
        if ($agency->stripe_customer_id === null) {
            throw ValidationException::withMessages(['topup' => 'Set up your '.Brand::name().' plan’s billing first.']);
        }
        $pack = (array) config('copilot.topup');
        $topup = CopilotTopup::query()->create(['agency_id' => $agency->id, 'requests' => (int) $pack['requests'], 'price_cents' => (int) $pack['price_cents'], 'period' => self::period(), 'bought_by' => $by->id]);
        try {
            $item = $this->stripe->post('/v1/invoiceitems', [
                'customer' => $agency->stripe_customer_id, 'amount' => $topup->price_cents, 'currency' => 'aud',
                'description' => "Copilot top-up: {$topup->requests} more requests for ".now('Australia/Sydney')->format('F Y'),
            ], idempotencyKey: "soldly-copilot-topup-{$topup->id}");
        } catch (Throwable $e) {
            $topup->delete(); // not charged, so not given
            report($e);
            throw ValidationException::withMessages(['topup' => 'The top-up couldn’t be added to your invoice. Try again shortly.']);
        }
        $topup->forceFill(['stripe_invoice_item' => (string) ($item['id'] ?? '')])->save();

        return $topup;
    }

    /** @return array{0: Carbon} */
    public function bounds(): array
    {
        return [now('Australia/Sydney')->startOfMonth()->utc()];
    }
}
