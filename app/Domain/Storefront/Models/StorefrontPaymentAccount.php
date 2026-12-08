<?php

namespace App\Domain\Storefront\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An agency storefront's own Stripe account (Stripe Connect, standard). The agency is the
 * merchant: sellers' payments land there, and the agency sees its own payouts and refunds.
 *
 * @property int $id
 * @property int $storefront_id
 * @property string $stripe_account_id
 * @property string $status pending | restricted | active | disconnected
 * @property bool $charges_enabled
 * @property bool $payouts_enabled
 * @property bool $details_submitted
 * @property list<string>|null $requirements
 * @property Carbon|null $connected_at
 * @property-read Storefront $storefront
 */
class StorefrontPaymentAccount extends Model
{
    protected $fillable = ['storefront_id', 'stripe_account_id', 'status', 'charges_enabled', 'payouts_enabled', 'details_submitted', 'requirements', 'connected_at'];

    protected function casts(): array
    {
        return [
            'charges_enabled' => 'boolean',
            'payouts_enabled' => 'boolean',
            'details_submitted' => 'boolean',
            'requirements' => 'array',
            'connected_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Storefront, $this>
     */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    public function canTakePayments(): bool
    {
        return $this->status === 'active' && $this->charges_enabled;
    }

    public function label(): string
    {
        return match ($this->status) {
            'active' => 'Connected',
            'restricted' => 'Stripe needs more details',
            'disconnected' => 'Disconnected',
            default => 'Setup not finished',
        };
    }
}
