<?php

namespace App\Domain\Campaigns\Models;

use App\Domain\Listing\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A campaign for one listing moment (Sprint 12.5).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $listing_id
 * @property string $moment just_listed, price_update, open_home, under_offer or sold
 * @property string $status waiting, scheduled, sending, sent or cancelled
 * @property string $token
 * @property string|null $caption
 * @property array<string, string>|null $captions one per platform: facebook, instagram, linkedin (Sprint 46.1)
 * @property string|null $tone
 * @property string|null $alt_text
 * @property string|null $email_subject
 * @property string|null $email_intro
 * @property string|null $sms_text
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $sent_at
 * @property int $visits
 * @property Carbon|null $created_at
 */
class Campaign extends Model
{
    public const MOMENTS = ['just_listed' => 'Just listed', 'price_update' => 'New price', 'open_home' => 'Open home', 'under_offer' => 'Under offer', 'sold' => 'Just sold'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'waiting', 'visits' => 0];

    protected function casts(): array
    {
        return ['captions' => 'array', 'approved_at' => 'datetime', 'scheduled_at' => 'datetime', 'sent_at' => 'datetime', 'visits' => 'integer'];
    }

    /** The caption for one platform, falling back to the single caption (Sprint 46.1). */
    public function captionFor(string $channel): string
    {
        $c = $this->captions[$channel] ?? null;

        return is_string($c) && trim($c) !== '' ? $c : (string) $this->caption;
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return HasMany<CampaignItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CampaignItem::class);
    }

    public function label(): string
    {
        return self::MOMENTS[$this->moment] ?? $this->moment;
    }
}
