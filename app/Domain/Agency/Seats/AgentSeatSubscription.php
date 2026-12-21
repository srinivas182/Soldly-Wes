<?php

namespace App\Domain\Agency\Seats;

use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An agent's own subscription for their plan, when the agency chose that the agent pays (Sprint 51.5).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property int $agency_plan_id
 * @property BillingInterval $interval
 * @property string $status unpaid, active, past_due or cancelled
 * @property string|null $stripe_customer_id
 * @property string|null $stripe_subscription_id
 * @property Carbon|null $current_period_ends_at
 * @property-read AgencyPlan $plan
 * @property-read Agency $agency
 * @property-read User $user
 */
class AgentSeatSubscription extends Model
{
    protected $fillable = ['agency_id', 'user_id', 'agency_plan_id', 'interval', 'status', 'stripe_customer_id', 'stripe_subscription_id', 'current_period_ends_at'];

    protected function casts(): array
    {
        return ['interval' => BillingInterval::class, 'current_period_ends_at' => 'datetime'];
    }

    /** @return BelongsTo<AgencyPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(AgencyPlan::class, 'agency_plan_id');
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function paid(): bool
    {
        return in_array($this->status, ['active', 'past_due'], true);
    }
}
