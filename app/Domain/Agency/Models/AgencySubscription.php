<?php

namespace App\Domain\Agency\Models;

use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An agency's subscription to a SoldSolo plan. Starts as a card-free trial; Stripe Billing takes
 * over once the agency adds a card, and webhooks keep this row in step.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $agency_plan_id
 * @property BillingInterval $interval
 * @property SubscriptionStatus $status
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $current_period_ends_at
 * @property bool $cancel_at_period_end
 * @property string|null $stripe_subscription_id
 * @property string|null $stripe_item_id
 * @property Carbon|null $grace_ends_at
 * @property Carbon|null $paused_at
 * @property list<int>|null $trial_reminders_sent
 * @property Carbon|null $ended_at
 * @property Carbon|null $converted_at first paid after the trial
 * @property-read Agency $agency
 * @property-read AgencyPlan $plan
 */
class AgencySubscription extends Model
{
    use Auditable;

    protected $fillable = [
        'agency_id', 'agency_plan_id', 'interval', 'status', 'trial_ends_at', 'current_period_ends_at',
        'cancel_at_period_end', 'stripe_subscription_id', 'stripe_item_id', 'grace_ends_at', 'paused_at',
        'trial_reminders_sent', 'ended_at', 'converted_at',
    ];

    protected function casts(): array
    {
        return [
            'interval' => BillingInterval::class,
            'status' => SubscriptionStatus::class,
            'trial_ends_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'grace_ends_at' => 'datetime',
            'paused_at' => 'datetime',
            'trial_reminders_sent' => 'array',
            'ended_at' => 'datetime',
            'converted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /**
     * @return BelongsTo<AgencyPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(AgencyPlan::class, 'agency_plan_id');
    }

    /** Has a card and a live Stripe subscription. */
    public function hasCard(): bool
    {
        return $this->stripe_subscription_id !== null;
    }

    public function trialDaysLeft(): ?int
    {
        if ($this->status !== SubscriptionStatus::Trialing || $this->trial_ends_at === null) {
            return null;
        }

        return max(0, (int) ceil(now()->diffInSeconds($this->trial_ends_at, false) / 86400));
    }

    public function allowsNewListings(): bool
    {
        return $this->status->allowsNewListings();
    }

    /** Monthly recurring revenue from this subscription, in cents (yearly plans spread over 12 months). */
    public function monthlyCents(): int
    {
        return $this->interval === BillingInterval::Year ? (int) round($this->plan->yearly_price_cents / 12) : $this->plan->monthly_price_cents;
    }

    public function priceCents(): int
    {
        return $this->interval === BillingInterval::Year ? $this->plan->yearly_price_cents : $this->plan->monthly_price_cents;
    }
}
