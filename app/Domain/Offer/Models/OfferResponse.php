<?php

namespace App\Domain\Offer\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An answer to an offer, kept forever as part of the offers register.
 *
 * @property int $id
 * @property int $offer_id
 * @property int|null $offer_version_id
 * @property string $action accept, decline, counter, defer, undefer, fell_through or confirm_final
 * @property string $role seller, agent, vendor or buyer
 * @property int|null $user_id
 * @property string|null $reason
 * @property Carbon $created_at
 * @property-read User|null $user
 */
class OfferResponse extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = [
        'accept' => 'Accepted',
        'decline' => 'Declined',
        'counter' => 'Countered',
        'defer' => 'Put aside for later',
        'undefer' => 'Brought back',
        'fell_through' => 'Fell through',
        'confirm_final' => 'Confirmed as best and final',
    ];

    protected $fillable = ['offer_id', 'offer_version_id', 'action', 'role', 'user_id', 'reason'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
