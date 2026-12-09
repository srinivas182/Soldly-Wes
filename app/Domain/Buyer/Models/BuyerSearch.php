<?php

namespace App\Domain\Buyer\Models;

use App\Domain\Buyer\Matching\MatchScores;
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
 * @property string|null $name
 * @property list<string>|null $channels email, push
 * @property int|null $min_bathrooms
 * @property int|null $min_car_spaces
 * @property int|null $min_land_m2
 * @property list<string>|null $features must-haves, from config('listing.features')
 * @property string|null $keywords
 * @property list<string>|null $sale_methods
 * @property bool $private_only
 * @property int|null $radius_km
 * @property Carbon|null $last_opened_at
 * @property Carbon|null $last_sent_at
 * @property Carbon|null $keep_asked_at
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read Storefront|null $storefront
 */
class BuyerSearch extends Model
{
    protected $guarded = ['id'];

    /** Fields that change which homes match; saving any of them rescores the search (Sprint 9.3). */
    public const MATCH_FIELDS = ['confirmed_at', 'stopped_at', 'property_types', 'min_price', 'max_price', 'min_bedrooms', 'min_bathrooms', 'min_car_spaces',
        'min_land_m2', 'features', 'keywords', 'sale_methods', 'private_only', 'radius_km', 'storefront_id'];

    protected static function booted(): void
    {
        static::saved(function (BuyerSearch $search): void {
            // New searches are scored once their suburbs are attached (the code that makes them calls
            // MatchScores::searchChanged after syncing them).
            if ($search->wasChanged(self::MATCH_FIELDS)) {
                app(MatchScores::class)->searchChanged($search);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'property_types' => 'array',
            'min_price' => 'integer',
            'max_price' => 'integer',
            'min_bedrooms' => 'integer',
            'confirmed_at' => 'datetime',
            'stopped_at' => 'datetime',
            'channels' => 'array',
            'min_bathrooms' => 'integer',
            'min_car_spaces' => 'integer',
            'min_land_m2' => 'integer',
            'features' => 'array',
            'sale_methods' => 'array',
            'private_only' => 'boolean',
            'radius_km' => 'integer',
            'last_opened_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'keep_asked_at' => 'datetime',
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

    /** @return list<string> */
    public function channelList(): array
    {
        return $this->channels === null || $this->channels === [] ? ['email'] : $this->channels;
    }

    /** A short description: "Houses in Manly or Balgowlah, up to $2.4m, 3+ beds". */
    public function summary(): string
    {
        $types = $this->property_types === [] ? 'Homes' : implode(' or ', array_map(fn (string $t) => match ($t) {
            'house' => 'houses', 'unit' => 'units', 'townhouse' => 'townhouses', 'land' => 'land', default => $t,
        }, $this->property_types));
        $suburbs = $this->exists ? $this->loadMissing('suburbs')->suburbs->pluck('name')->take(3)->join(', ', ' or ') : '';
        $parts = [ucfirst($types).($suburbs !== '' ? ' in '.$suburbs : '').($this->radius_km ? " (+{$this->radius_km} km)" : '')];
        $money = fn (int $v) => $v >= 1_000_000 ? '$'.rtrim(rtrim(number_format($v / 1_000_000, 2), '0'), '.').'m' : '$'.number_format(intdiv($v, 1000)).'k';
        if ($this->min_price !== null && $this->max_price !== null) {
            $parts[] = $money($this->min_price).' to '.$money($this->max_price);
        } elseif ($this->max_price !== null) {
            $parts[] = 'up to '.$money($this->max_price);
        } elseif ($this->min_price !== null) {
            $parts[] = 'from '.$money($this->min_price);
        }
        if ($this->min_bedrooms) {
            $parts[] = $this->min_bedrooms.'+ beds';
        }

        return implode(', ', $parts);
    }

    public function label(): string
    {
        return $this->name !== null && $this->name !== '' ? $this->name : $this->summary();
    }
}
