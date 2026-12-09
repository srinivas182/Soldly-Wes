<?php

namespace App\Domain\Identity\SignIn;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property string $purpose
 * @property string|null $redirect_to
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property string|null $code_hash
 * @property int $attempts
 * @property-read User $user
 */
class LoginToken extends Model
{
    protected $fillable = ['user_id', 'token_hash', 'purpose', 'redirect_to', 'expires_at', 'used_at', 'code_hash', 'attempts'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'attempts' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
