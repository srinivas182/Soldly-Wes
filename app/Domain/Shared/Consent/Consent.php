<?php

namespace App\Domain\Shared\Consent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A record that someone agreed to something (Privacy Act and Spam Act evidence): what they
 * saw, when, and from where. Withdrawing sets withdrawn_at; records are never edited.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $email
 * @property string $purpose
 * @property string $wording_version
 * @property string $wording
 * @property string $source
 * @property string|null $ip_address
 * @property Carbon $given_at
 * @property Carbon|null $withdrawn_at
 */
class Consent extends Model
{
    protected $fillable = ['user_id', 'email', 'purpose', 'wording_version', 'wording', 'source', 'ip_address', 'given_at', 'withdrawn_at'];

    protected function casts(): array
    {
        return [
            'given_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }
}
