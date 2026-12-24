<?php

namespace App\Domain\Identity\Devices;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A browser or phone an account has signed in on (Sprint 62.2).
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property string|null $browser
 * @property string|null $platform
 * @property string|null $ip_address
 * @property Carbon|null $last_used_at
 * @property Carbon|null $trusted_until
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
class UserDevice extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'trusted_until' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return trim(($this->browser ?? 'A browser').' on '.($this->platform ?? 'an unknown system'));
    }

    public function isTrusted(): bool
    {
        return $this->revoked_at === null && $this->trusted_until !== null && $this->trusted_until->isFuture();
    }
}
