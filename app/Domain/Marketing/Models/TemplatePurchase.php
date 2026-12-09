<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An agency's one-off purchase of a paid template (Sprint 12.3).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $marketing_template_id
 * @property int|null $template_designer_id
 * @property int|null $user_id
 * @property int $price_cents GST included
 * @property int $gst_cents
 * @property int $designer_cents
 * @property string $status pending, paid or refunded
 * @property string|null $stripe_session_id
 * @property string|null $stripe_payment_intent
 * @property string|null $invoice_number
 * @property Carbon|null $paid_at
 * @property Carbon|null $refunded_at
 */
class TemplatePurchase extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending', 'gst_cents' => 0, 'designer_cents' => 0];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'refunded_at' => 'datetime', 'price_cents' => 'integer', 'gst_cents' => 'integer', 'designer_cents' => 'integer'];
    }

    /**
     * @return BelongsTo<MarketingTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(MarketingTemplate::class, 'marketing_template_id');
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
}
