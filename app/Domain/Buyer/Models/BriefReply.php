<?php

namespace App\Domain\Buyer\Models;

use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A seller's or agency's answer to a brief: a live listing, a preview of a home not yet live, or a
 * short description of an off-market home. Sent through SoldSolo; the buyer decides whether to share
 * their details.
 *
 * @property int $id
 * @property int $buyer_brief_id
 * @property int $sender_user_id
 * @property int|null $agency_id
 * @property int|null $listing_id
 * @property string $kind listing | preview | offmarket
 * @property string|null $text
 * @property string $status sent | seen | accepted | declined | reported | removed
 * @property Carbon|null $seen_at
 * @property Carbon|null $answered_at
 * @property string|null $report_reason
 * @property int|null $enquiry_id
 * @property Carbon|null $created_at
 * @property-read BuyerBrief $brief
 * @property-read User $sender
 * @property-read Listing|null $listing
 */
class BriefReply extends Model
{
    protected $fillable = ['buyer_brief_id', 'sender_user_id', 'agency_id', 'listing_id', 'kind', 'text', 'status', 'seen_at', 'answered_at', 'report_reason', 'enquiry_id'];

    protected function casts(): array
    {
        return ['seen_at' => 'datetime', 'answered_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<BuyerBrief, $this>
     */
    public function brief(): BelongsTo
    {
        return $this->belongsTo(BuyerBrief::class, 'buyer_brief_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }
}
