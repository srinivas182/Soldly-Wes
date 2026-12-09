<?php

namespace App\Domain\Marketplace\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How an agency listing's vendor report goes out: how often, to whom, held or not, and the
 * agent's note for the next one.
 *
 * @property int $id
 * @property int $listing_id
 * @property string $frequency weekly | fortnightly | off
 * @property list<array{name: string, email: string}>|null $recipients
 * @property Carbon|null $held_until
 * @property string|null $note
 * @property Carbon|null $note_written_at
 * @property Carbon|null $last_sent_at
 */
class VendorReportSetting extends Model
{
    protected $fillable = ['listing_id', 'frequency', 'recipients', 'held_until', 'note'];

    protected function casts(): array
    {
        return ['recipients' => 'array', 'held_until' => 'date', 'note_written_at' => 'datetime', 'last_sent_at' => 'datetime'];
    }
}
