<?php

namespace App\Domain\Demo\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something the demo site would have sent (Sprint 14.6).
 *
 * @property int $id
 * @property string $kind
 * @property string|null $to
 * @property string|null $subject
 * @property string|null $body
 * @property string|null $host
 * @property string|null $method
 * @property string|null $path
 * @property array<string, mixed>|null $payload
 * @property Carbon|null $created_at
 */
class DemoMessage extends Model
{
    public const KINDS = ['email' => 'Email', 'sms' => 'Text message', 'whatsapp' => 'WhatsApp', 'portal' => 'Property portal', 'crm' => 'CRM', 'payment' => 'Payment', 'calendar' => 'Calendar', 'feed' => 'Feed upload', 'other' => 'Other service'];

    public const UPDATED_AT = null;

    protected $fillable = ['kind', 'to', 'subject', 'body', 'host', 'method', 'path', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
