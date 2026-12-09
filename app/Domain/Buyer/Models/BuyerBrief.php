<?php

namespace App\Domain\Buyer\Models;

use App\Domain\Geo\Models\Suburb;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A buyer-wanted brief: what a buyer (or a licensed buyer's agent for a client) is looking for.
 * Sellers and agencies see it without names or contact details.
 *
 * @property int $id
 * @property int $user_id
 * @property string $posted_as buyer | agent
 * @property string|null $agent_licence
 * @property string|null $agent_licence_state
 * @property Carbon|null $licence_verified_at
 * @property list<string>|null $property_types
 * @property int|null $min_bedrooms
 * @property int|null $max_price
 * @property list<string>|null $features
 * @property string $finance preapproved | cash | arranging | not_yet
 * @property string $timing now | 3_months | 6_months | exploring
 * @property string|null $note
 * @property string $status live | paused | expired | removed
 * @property Carbon $expires_at
 * @property int $reports
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read Collection<int, Suburb> $suburbs
 * @property-read Collection<int, BriefReply> $replies
 */
class BuyerBrief extends Model
{
    public const FINANCE = ['preapproved' => 'pre-approved', 'cash' => 'paying cash', 'arranging' => 'arranging finance', 'not_yet' => 'finance not arranged yet'];

    public const TIMING = ['now' => 'ready now', '3_months' => 'within 3 months', '6_months' => 'within 6 months', 'exploring' => 'just looking'];

    protected $fillable = ['user_id', 'posted_as', 'agent_licence', 'agent_licence_state', 'licence_verified_at', 'licence_verified_by', 'property_types', 'min_bedrooms',
        'max_price', 'features', 'finance', 'timing', 'note', 'status', 'expires_at', 'reports'];

    protected function casts(): array
    {
        return ['property_types' => 'array', 'features' => 'array', 'min_bedrooms' => 'integer', 'max_price' => 'integer', 'expires_at' => 'datetime',
            'licence_verified_at' => 'datetime', 'reports' => 'integer'];
    }

    /**
     * Live, not expired, and (for buyer's agents) with a checked licence.
     *
     * @param  Builder<BuyerBrief>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('status', 'live')->where('expires_at', '>', now())
            ->where(fn ($q) => $q->where('posted_as', 'buyer')->orWhereNotNull('licence_verified_at'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsToMany<Suburb, $this>
     */
    public function suburbs(): BelongsToMany
    {
        return $this->belongsToMany(Suburb::class, 'buyer_brief_suburb');
    }

    /**
     * @return HasMany<BriefReply, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(BriefReply::class);
    }

    /**
     * The anonymous card: "A buyer looking for a 4-bed house in Manly or Balgowlah, up to $2.4m,
     * pre-approved, ready now."
     */
    public function summary(): string
    {
        $who = $this->posted_as === 'agent' ? "A buyer's agent for a client" : 'A buyer';
        $types = $this->property_types === null || $this->property_types === [] ? 'home' : implode(' or ', array_map(fn ($t) => match ($t) {
            'unit' => 'apartment or unit', default => $t,
        }, $this->property_types));
        $beds = $this->min_bedrooms ? $this->min_bedrooms.'-bed ' : '';
        $suburbs = $this->loadMissing('suburbs')->suburbs->pluck('name')->take(4)->join(', ', ' or ');
        $money = $this->max_price !== null ? ($this->max_price >= 1_000_000 ? ', up to $'.rtrim(rtrim(number_format($this->max_price / 1_000_000, 2), '0'), '.').'m' : ', up to $'.number_format(intdiv($this->max_price, 1000)).'k') : '';

        return "{$who} looking for a {$beds}{$types} in {$suburbs}{$money}, ".(self::FINANCE[$this->finance] ?? $this->finance).', '.(self::TIMING[$this->timing] ?? $this->timing).'.';
    }

    /** The brief as a saved search, so the matching engine can score homes against it. */
    public function asSearch(): BuyerSearch
    {
        $search = new BuyerSearch([
            'property_types' => $this->property_types ?? [],
            'max_price' => $this->max_price,
            'min_bedrooms' => $this->min_bedrooms,
            'features' => $this->features ?? [],
        ]);
        $search->user_id = $this->user_id;
        $search->setRelation('suburbs', $this->loadMissing('suburbs')->suburbs);
        $search->setRelation('storefront', null);

        return $search;
    }
}
