<?php

namespace App\Domain\Leads\Models;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\AssistedLeadFees;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An owner's "match me with agents" request (Sprint 29.5). Not agency data: it belongs to no
 * agency until agents accept it, and agents only see the owner's details once they have.
 *
 * @property int $id
 * @property int $suburb_id
 * @property int|null $user_id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $address
 * @property string|null $property_type
 * @property string|null $timing
 * @property string|null $message
 * @property string $status open, filled or closed
 * @property int $accepted_count
 * @property Carbon $due_at
 * @property Carbon $closes_at
 * @property Carbon|null $switched_at the seller used their one free switch (Sprint 70.2)
 * @property Carbon|null $owner_told_at
 * @property bool $chosen_by_owner the owner chose which agents get it (Sprint 71.6)
 * @property Carbon|null $created_at
 * @property-read Suburb $suburb
 */
class AppraisalMatch extends Model
{
    /** The first this many agents to accept get the owner's details (owner decision, 13 December 2026). */
    /** How many agents may accept while leads are free. */
    public const PLACES = 3;

    /** Agents who may accept: one when HQ charges a lead fee, so the lead is that agency's alone (Sprint 70.1). */
    public static function places(): int
    {
        return app(AssistedLeadFees::class)->paid() ? 1 : self::PLACES;
    }

    protected $fillable = ['suburb_id', 'user_id', 'name', 'email', 'phone', 'address', 'property_type', 'timing', 'message', 'status', 'accepted_count', 'due_at', 'closes_at', 'owner_told_at', 'switched_at', 'chosen_by_owner'];

    protected function casts(): array
    {
        return [
            'chosen_by_owner' => 'boolean', 'accepted_count' => 'integer', 'due_at' => 'datetime', 'closes_at' => 'datetime', 'owner_told_at' => 'datetime', 'switched_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Suburb, $this>
     */
    public function suburb(): BelongsTo
    {
        return $this->belongsTo(Suburb::class);
    }

    /**
     * @return HasMany<AppraisalMatchAgent, $this>
     */
    public function agents(): HasMany
    {
        return $this->hasMany(AppraisalMatchAgent::class);
    }

    public function placesLeft(): int
    {
        return max(0, self::places() - $this->accepted_count);
    }
}
