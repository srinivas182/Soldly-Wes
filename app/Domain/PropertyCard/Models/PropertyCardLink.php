<?php

namespace App\Domain\PropertyCard\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A helper's link to chosen rooms of a Property Card (Sprint 72.5). 40 random characters; looked up by its hash; ends
 * by itself.
 *
 * @property int $id
 * @property string $property_card_id
 * @property string $token_hash
 * @property string $token
 * @property string $name
 * @property string $role
 * @property list<int> $room_ids
 * @property Carbon $expires_at
 * @property Carbon|null $ended_at
 * @property Carbon|null $opened_at
 */
class PropertyCardLink extends Model
{
    public const ROLES = ['photographer' => 'Photographer', 'trade' => 'Trade', 'family' => 'Family or a friend', 'other' => 'Someone else'];

    public const DAYS = [1, 7, 30];

    protected $fillable = ['property_card_id', 'token_hash', 'token', 'name', 'role', 'room_ids', 'expires_at', 'ended_at', 'opened_at'];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'room_ids' => 'array', 'expires_at' => 'datetime', 'ended_at' => 'datetime', 'opened_at' => 'datetime'];
    }

    /** @return BelongsTo<PropertyCard, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(PropertyCard::class, 'property_card_id');
    }

    public function live(): bool
    {
        return $this->ended_at === null && $this->expires_at->isFuture();
    }
}
