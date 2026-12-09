<?php

namespace App\Domain\Esign\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something that happened to an envelope: sent, opened, code confirmed, consented, viewed, signed,
 * declined, reminded, completed, voided. The signing certificate lists them.
 *
 * @property int $id
 * @property int $envelope_id
 * @property int|null $envelope_signer_id
 * @property string $event
 * @property array<string, mixed>|null $detail
 * @property string|null $ip
 * @property Carbon|null $created_at
 */
class EnvelopeEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['envelope_id', 'envelope_signer_id', 'event', 'detail', 'ip'];

    protected function casts(): array
    {
        return ['detail' => 'array'];
    }
}
