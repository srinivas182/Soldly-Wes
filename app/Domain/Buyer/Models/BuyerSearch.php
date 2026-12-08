<?php

namespace App\Domain\Buyer\Models;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A buyer's alert: where they want to buy, what and for how much. Only confirmed, active
 * searches count as buyers looking.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $storefront_id
 * @property list<string> $property_types
 * @property int|null $min_price
 * @property int|null $max_price
 * @property int|null $min_bedrooms
 * @property string $frequency
 * @property string $token
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $stopped_at
 * @property-read User $user
 * @property-read Storefront|null $storefront
 */
class BuyerSearch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'property_types' => 'array',
            'min_price' => 'integer',
            'max_price' => 'integer',
            'min_bedrooms' => 'integer',
            'confirmed_at' => 'datetime',
            'stopped_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Storefront, $this>
     */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    /**
     * @return BelongsToMany<Suburb, $this>
     */
    public function suburbs(): BelongsToMany
    {
        return $this->belongsToMany(Suburb::class, 'buyer_search_suburb');
    }

    /**
     * @param  Builder<BuyerSearch>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereNotNull('confirmed_at')->whereNull('stopped_at');
    }

    public function isLive(): bool
    {
        return $this->confirmed_at !== null && $this->stopped_at === null;
    }
}
