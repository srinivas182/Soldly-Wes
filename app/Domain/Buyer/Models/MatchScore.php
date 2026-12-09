<?php

namespace App\Domain\Buyer\Models;

use App\Domain\Listing\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A live listing's score against a live saved search, with its reasons. Kept fresh through the
 * outbox when either changes; removed when either ends.
 *
 * @property int $id
 * @property int $listing_id
 * @property int $buyer_search_id
 * @property int $user_id
 * @property int $score
 * @property list<string>|null $reasons
 * @property Carbon $computed_at
 * @property-read Listing|null $listing
 * @property-read BuyerSearch $search
 */
class MatchScore extends Model
{
    public $timestamps = false;

    protected $fillable = ['listing_id', 'buyer_search_id', 'user_id', 'score', 'reasons', 'computed_at'];

    protected function casts(): array
    {
        return ['score' => 'integer', 'reasons' => 'array', 'computed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<BuyerSearch, $this>
     */
    public function search(): BelongsTo
    {
        return $this->belongsTo(BuyerSearch::class, 'buyer_search_id');
    }
}
