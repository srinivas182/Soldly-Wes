<?php

namespace App\Domain\Billing\Models;

use App\Domain\Marketing\Models\SellerPackage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property int|null $seller_package_id
 * @property string $description
 * @property int $quantity
 * @property int $unit_price_cents
 * @property int $total_cents
 * @property bool $is_addon
 * @property string|null $kind "sre": the SRE part of a Soldly package (Sprint 31.4)
 * @property-read SellerPackage|null $package
 * @property-read Order $order
 */
class OrderItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price_cents' => 'integer', 'total_cents' => 'integer', 'is_addon' => 'boolean'];
    }

    /**
     * @return BelongsTo<SellerPackage, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SellerPackage::class, 'seller_package_id');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
