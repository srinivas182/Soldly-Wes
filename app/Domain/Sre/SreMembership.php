<?php

namespace App\Domain\Sre;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An agency's or private seller's socialrealestate.ai account, linked through SRE sign-in.
 * Only a paid plan makes a member; a lapsed paid plan keeps member benefits for a grace period.
 *
 * @property int $id
 * @property int|null $agency_id
 * @property int|null $user_id
 * @property string $account_id
 * @property string|null $account_name
 * @property string|null $plan_code
 * @property string|null $plan_name
 * @property bool $paid
 * @property string $plan_status
 * @property Carbon|null $renews_at
 * @property array{used?: int, limit?: int}|null $listing_quota
 * @property Carbon|null $lapsed_at
 * @property string|null $discount_coupon
 * @property Carbon|null $checked_at
 * @property int|null $linked_by
 * @property Carbon|null $consented_at the agent agreed to Soldly creating their SRE account (Sprint 31.3)
 * @property list<string>|null $shared details shared with SRE
 * @property bool $created_by_soldly
 * @property Carbon|null $profile_synced_at
 * @property Carbon|null $created_at
 */
class SreMembership extends Model
{
    protected $fillable = ['agency_id', 'user_id', 'account_id', 'account_name', 'plan_code', 'plan_name', 'paid', 'plan_status', 'renews_at', 'listing_quota', 'lapsed_at', 'discount_coupon', 'checked_at', 'linked_by', 'consented_at', 'shared', 'created_by_soldly', 'profile_synced_at'];

    protected function casts(): array
    {
        return ['paid' => 'boolean', 'renews_at' => 'date', 'listing_quota' => 'array', 'lapsed_at' => 'datetime', 'checked_at' => 'datetime', 'consented_at' => 'datetime', 'shared' => 'array', 'created_by_soldly' => 'boolean', 'profile_synced_at' => 'datetime'];
    }

    /** A paid plan that is active, or lapsed within the grace period. */
    public function isMember(): bool
    {
        if (! $this->paid) {
            return false;
        }
        if ($this->plan_status === 'active') {
            return true;
        }

        return $this->lapsed_at !== null && $this->lapsed_at->gt(now()->subDays((int) config('sre.grace_days', 7)));
    }

    /** Plain words for the account pages. */
    public function summary(): string
    {
        $plan = $this->plan_name ?? 'no plan';
        if ($this->isMember() && $this->plan_status !== 'active') {
            return "{$plan} (payment overdue; member price kept until ".$this->lapsed_at?->addDays((int) config('sre.grace_days', 7))->format('j M').')';
        }

        return $this->isMember() ? "{$plan} member" : ($this->paid ? "{$plan} (lapsed)" : "{$plan} (free; members are on a paid plan)");
    }
}
