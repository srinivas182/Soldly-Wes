<?php

namespace App\Domain\Mobile\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A phone signed in to the app (Sprint 15B.2).
 *
 * @property int $id
 * @property int $user_id
 * @property string $platform
 * @property string $token
 * @property string|null $label
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $last_sent_at
 */
class DeviceToken extends Model
{
    protected $fillable = ['user_id', 'platform', 'token', 'label', 'last_seen_at', 'last_sent_at'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'last_sent_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
