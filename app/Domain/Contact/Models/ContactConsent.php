<?php

namespace App\Domain\Contact\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $contact_id
 * @property string $purpose
 * @property string|null $channel
 * @property string $source
 * @property string|null $notice_version
 * @property Carbon $given_at
 * @property Carbon|null $withdrawn_at
 */
class ContactConsent extends Model
{
    protected $fillable = ['contact_id', 'purpose', 'channel', 'source', 'notice_version', 'given_at', 'withdrawn_at'];

    protected function casts(): array
    {
        return ['given_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }
}
