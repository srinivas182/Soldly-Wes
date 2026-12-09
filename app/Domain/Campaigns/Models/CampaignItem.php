<?php

namespace App\Domain\Campaigns\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One channel of a campaign (Sprint 12.5).
 *
 * @property int $id
 * @property int $campaign_id
 * @property string $channel facebook, instagram, linkedin, email or sms
 * @property int|null $social_account_id
 * @property string $status pending, sent, failed or skipped
 * @property string|null $external_id
 * @property string|null $image_token
 * @property string|null $image_path
 * @property array<string, int>|null $metrics
 * @property string|null $error
 * @property Carbon|null $sent_at
 * @property Carbon|null $metrics_at
 */
class CampaignItem extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['metrics' => 'array', 'sent_at' => 'datetime', 'metrics_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * @return BelongsTo<SocialAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }
}
