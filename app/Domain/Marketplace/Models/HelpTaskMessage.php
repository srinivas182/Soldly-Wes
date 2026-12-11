<?php

namespace App\Domain\Marketplace\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A message in a Get Help task's workspace, between the seller and the agency (or from SoldSolo).
 *
 * @property int $id
 * @property int $help_task_id
 * @property int|null $user_id
 * @property string $side seller | agency | soldly
 * @property string $body
 * @property Carbon $created_at
 * @property-read User|null $user
 */
class HelpTaskMessage extends Model
{
    protected $fillable = ['help_task_id', 'user_id', 'side', 'body'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
