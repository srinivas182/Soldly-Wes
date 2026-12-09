<?php

namespace App\Domain\Buyer\Models;

use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A home a buyer saved. With notify on, they hear when its price changes, an inspection is added,
 * it goes under offer, sells or comes back on the market.
 *
 * @property int $id
 * @property int $user_id
 * @property int $listing_id
 * @property string|null $note
 * @property bool $notify
 * @property string|null $last_price
 * @property string|null $last_status
 * @property string|null $last_change
 * @property Carbon|null $last_change_at
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read Listing|null $listing
 */
class SavedHome extends Model
{
    protected $fillable = ['user_id', 'listing_id', 'note', 'notify', 'last_price', 'last_status', 'last_change', 'last_change_at'];

    protected function casts(): array
    {
        return ['notify' => 'boolean', 'last_change_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }
}
