<?php

namespace App\Domain\Billing\Models;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Something someone pays for: a seller's package with add-ons, or an agency's plan payment.
 * The seller of record (and invoice issuer) is the agency, or SoldSolo when there is no agency.
 *
 * @property int $id
 * @property string $public_id
 * @property OrderKind $kind
 * @property OrderStatus $status
 * @property int|null $storefront_id
 * @property int|null $agency_id
 * @property int|null $user_id
 * @property int|null $listing_id
 * @property int|null $promo_code_id
 * @property string $buyer_name
 * @property string $buyer_email
 * @property string|null $buyer_abn
 * @property int $subtotal_cents
 * @property int $discount_cents
 * @property int $total_cents
 * @property int $gst_cents
 * @property int $refunded_cents
 * @property string|null $stripe_account
 * @property string|null $stripe_checkout_session_id
 * @property string|null $stripe_payment_intent_id
 * @property string|null $stripe_invoice_id
 * @property string|null $payment_method
 * @property string|null $pay_later_partner property_credit or campaignagent (Sprint 48.3)
 * @property string|null $pay_later_status awaiting, approved or declined
 * @property string|null $pay_later_reference the partner's reference
 * @property Carbon|null $pay_later_notified_at
 * @property int $sre_transfer_cents the SRE part paid to SRE's Stripe account with the charge (Sprint 48.1)
 * @property Carbon|null $paid_at
 * @property Carbon $created_at
 * @property-read Collection<int, OrderItem> $items
 * @property-read Agency|null $agency
 * @property-read User|null $user
 * @property-read Listing|null $listing
 * @property-read Storefront|null $storefront
 */
class Order extends Model
{
    use HasUlids;

    protected $guarded = ['id'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return [
            'kind' => OrderKind::class,
            'status' => OrderStatus::class,
            'pay_later_notified_at' => 'datetime',
            'subtotal_cents' => 'integer',
            'discount_cents' => 'integer',
            'total_cents' => 'integer',
            'gst_cents' => 'integer',
            'refunded_cents' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Storefront, $this>
     */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    public function refundableCents(): int
    {
        return max(0, $this->total_cents - $this->refunded_cents);
    }

    /**
     * Who issues the invoice: the agency for its own storefront sales, SoldSolo for everything
     * else, including agencies' SoldSolo subscriptions and website work (the agency is then the buyer).
     */
    public function issuerAgency(): ?Agency
    {
        return in_array($this->kind, [OrderKind::Subscription, OrderKind::WebsiteWork], true) ? null : $this->agency;
    }
}
