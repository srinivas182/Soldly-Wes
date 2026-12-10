<?php

namespace App\Domain\Network\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The network's licensee in charge for one state (Sprint 18.1).
 *
 * @property int $id
 * @property int $agency_id
 * @property string $state
 * @property int $user_id
 * @property string $licence_number
 * @property-read User $user
 */
class NetworkLicensee extends Model
{
    protected $fillable = ['agency_id', 'state', 'user_id', 'licence_number'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
