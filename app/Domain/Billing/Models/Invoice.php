<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\InvoiceType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A tax invoice, invoice or adjustment (credit) note. Issuer and buyer details are copied at the
 * time of issue, so the document never changes afterwards.
 *
 * @property int $id
 * @property string $public_id
 * @property string $issuer_key
 * @property string $number
 * @property InvoiceType $type
 * @property int|null $order_id
 * @property int|null $refund_id
 * @property int|null $original_invoice_id
 * @property int|null $agency_id
 * @property int|null $user_id
 * @property string $issuer_name
 * @property string|null $issuer_abn
 * @property bool $issuer_gst_registered
 * @property string|null $issuer_email
 * @property string $buyer_name
 * @property string $buyer_email
 * @property string|null $buyer_abn
 * @property list<array{description: string, quantity: int, unit_price_cents: int, total_cents: int, gst_cents: int}> $lines
 * @property int $total_cents
 * @property int $gst_cents
 * @property string|null $reason
 * @property Carbon $issued_at
 * @property-read Invoice|null $original
 * @property-read Order|null $order
 */
class Invoice extends Model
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
            'type' => InvoiceType::class,
            'issuer_gst_registered' => 'boolean',
            'lines' => 'array',
            'total_cents' => 'integer',
            'gst_cents' => 'integer',
            'issued_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function original(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'original_invoice_id');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function fileName(): string
    {
        return str_replace(' ', '-', strtolower($this->type->title())).'-'.$this->number.'.pdf';
    }
}
