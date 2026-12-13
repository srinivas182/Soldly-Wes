<?php

namespace App\Domain\Mailbox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An agent's own mailbox, Gmail or Microsoft 365 (Sprint 33.6).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property string $provider
 * @property string|null $account_email
 * @property array{access?: string, refresh?: string, expires_at?: int} $tokens
 * @property bool $send_from
 * @property Carbon|null $synced_through
 * @property string $status
 * @property string|null $last_error
 * @property Carbon|null $last_synced_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class MailConnection extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['tokens'];

    protected function casts(): array
    {
        return ['tokens' => 'encrypted:array', 'send_from' => 'boolean', 'synced_through' => 'datetime', 'last_synced_at' => 'datetime'];
    }
}
