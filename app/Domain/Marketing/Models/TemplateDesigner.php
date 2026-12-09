<?php

namespace App\Domain\Marketing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A designer who sells templates in the marketplace (Sprint 12.3).
 *
 * @property int $id
 * @property int $user_id
 * @property string $business_name
 * @property string|null $abn
 * @property string|null $website
 * @property string|null $about
 * @property string $status applied, approved, rejected or suspended
 * @property int $share_percent
 * @property string|null $stripe_account_id
 * @property string $stripe_status none, pending, active or restricted
 * @property bool $payouts_enabled
 * @property string|null $reason
 * @property Carbon|null $decided_at
 */
class TemplateDesigner extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'applied', 'share_percent' => 70, 'stripe_status' => 'none', 'payouts_enabled' => false];

    protected function casts(): array
    {
        return ['payouts_enabled' => 'boolean', 'share_percent' => 'integer', 'decided_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function canSellPaid(): bool
    {
        return $this->status === 'approved' && $this->stripe_status === 'active' && $this->payouts_enabled;
    }
}
