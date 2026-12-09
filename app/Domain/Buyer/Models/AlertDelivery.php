<?php

namespace App\Domain\Buyer\Models;

use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One alert about one home: a new match for a saved search (once per search and home), or a change
 * to a saved home. Links in alert emails go through its token, so clicks are counted.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $buyer_search_id
 * @property int|null $saved_home_id
 * @property int $listing_id
 * @property string $kind match | price | inspection | status
 * @property int|null $score
 * @property list<string>|null $reasons
 * @property string|null $summary
 * @property string|null $channel instant | daily | weekly
 * @property string $token
 * @property Carbon|null $sent_at
 * @property Carbon|null $pushed_at
 * @property Carbon|null $clicked_at
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read BuyerSearch|null $search
 * @property-read Listing|null $listing
 */
class AlertDelivery extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'buyer_search_id', 'saved_home_id', 'listing_id', 'kind', 'score', 'reasons', 'summary', 'channel', 'token', 'sent_at', 'pushed_at', 'clicked_at'];

    protected function casts(): array
    {
        return ['reasons' => 'array', 'score' => 'integer', 'sent_at' => 'datetime', 'pushed_at' => 'datetime', 'clicked_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<BuyerSearch, $this>
     */
    public function search(): BelongsTo
    {
        return $this->belongsTo(BuyerSearch::class, 'buyer_search_id');
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /** The tracked link in an alert: counts the click, then opens the listing. */
    public function url(): string
    {
        return url('/alerts/go/'.$this->token);
    }
}
