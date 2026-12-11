<?php

namespace App\Domain\Buyer\Models;

use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A home sent by a seller or agency to a matched buyer who asked to hear from sellers: an
 * invitation to a live listing, or a pre-market preview. SoldSolo sends it; the sender never learns
 * who the buyer is unless the buyer replies.
 *
 * @property int $id
 * @property int $listing_id
 * @property int $user_id
 * @property int|null $buyer_search_id
 * @property int|null $sender_user_id
 * @property int|null $agency_id
 * @property string $kind invite | preview
 * @property int $score
 * @property list<string>|null $reasons
 * @property string $token
 * @property string $status sent | opened | replied | declined
 * @property Carbon $sent_at
 * @property Carbon|null $opened_at
 * @property Carbon|null $replied_at
 * @property int|null $enquiry_id
 * @property-read Listing|null $listing
 * @property-read User $user
 */
class BuyerInvitation extends Model
{
    protected $fillable = ['listing_id', 'user_id', 'buyer_search_id', 'sender_user_id', 'agency_id', 'kind', 'score', 'reasons', 'token', 'status', 'sent_at', 'opened_at', 'replied_at', 'enquiry_id'];

    protected function casts(): array
    {
        return ['score' => 'integer', 'reasons' => 'array', 'sent_at' => 'datetime', 'opened_at' => 'datetime', 'replied_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function url(): string
    {
        return url('/homes-for-you/'.$this->token);
    }
}
