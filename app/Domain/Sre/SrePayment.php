<?php

namespace App\Domain\Sre;

use App\Domain\Billing\Models\Order;
use App\Domain\Listing\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A payment to socialrealestate.ai through Stripe (Sprint 48.1–48.2): the SRE part of a seller's
 * package, sent with the charge, or an SRE package charged in SRE's name.
 *
 * @property int $id
 * @property string $kind package_part or package
 * @property int|null $order_id
 * @property int|null $sre_order_id
 * @property int|null $listing_id
 * @property int|null $agency_id
 * @property int|null $payer_user_id
 * @property string $payer agency or user
 * @property int $amount_cents
 * @property string $status pending, needs_action, paid, failed, cancelled or refunded
 * @property string|null $stripe_payment_intent_id
 * @property string|null $stripe_checkout_session_id
 * @property string|null $pay_token
 * @property int $attempts
 * @property string|null $last_error
 * @property Carbon|null $paid_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $refunded_at
 * @property Carbon|null $created_at
 * @property-read SreOrder|null $sreOrder
 * @property-read Listing|null $listing
 */
class SrePayment extends Model
{
    protected $fillable = ['kind', 'order_id', 'sre_order_id', 'listing_id', 'agency_id', 'payer_user_id', 'payer', 'amount_cents', 'status', 'stripe_payment_intent_id',
        'stripe_checkout_session_id', 'pay_token', 'attempts', 'last_error', 'paid_at', 'cancelled_at', 'refunded_at'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'attempts' => 'integer', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime', 'refunded_at' => 'datetime'];
    }

    /** @return BelongsTo<SreOrder, $this> */
    public function sreOrder(): BelongsTo
    {
        return $this->belongsTo(SreOrder::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
