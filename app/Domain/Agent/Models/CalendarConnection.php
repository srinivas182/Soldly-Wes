<?php

namespace App\Domain\Agent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An agent's Google or Microsoft 365 calendar (Sprint 14.4).
 *
 * @property int $id
 * @property int $user_id
 * @property string $provider
 * @property string|null $account_email
 * @property array{access?: string, refresh?: string, expires_at?: int} $tokens
 * @property string $calendar_id
 * @property string|null $sync_token
 * @property string $status
 * @property string|null $last_error
 * @property Carbon|null $last_synced_at
 */
class CalendarConnection extends Model
{
    protected $fillable = ['user_id', 'provider', 'account_email', 'tokens', 'calendar_id', 'sync_token', 'status', 'last_error', 'last_synced_at'];

    protected $hidden = ['tokens', 'sync_token'];

    protected function casts(): array
    {
        return ['tokens' => 'encrypted:array', 'last_synced_at' => 'datetime'];
    }
}
