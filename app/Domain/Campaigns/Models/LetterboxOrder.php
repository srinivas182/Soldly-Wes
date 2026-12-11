<?php

namespace App\Domain\Campaigns\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A letterbox drop: postcards or DL flyers printed and delivered by a partner (Sprint 12.5).
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $campaign_id
 * @property int $listing_id
 * @property int $letterbox_partner_id
 * @property int|null $user_id
 * @property string $piece
 * @property string $moment
 * @property int $quantity
 * @property string $area
 * @property int $price_cents GST included
 * @property int $fee_cents SoldSolo's fee, inside the price
 * @property string $status pending, paid, printing, delivered or cancelled
 * @property string $partner_token
 * @property string|null $stripe_session_id
 * @property list<string>|null $proof
 * @property Carbon|null $paid_at
 * @property Carbon|null $delivered_at
 */
class LetterboxOrder extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['proof' => 'array', 'paid_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<LetterboxPartner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(LetterboxPartner::class, 'letterbox_partner_id');
    }
}
