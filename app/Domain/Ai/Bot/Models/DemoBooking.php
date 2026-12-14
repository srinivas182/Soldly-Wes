<?php

namespace App\Domain\Ai\Bot\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A demo booked in Soldly's own calendar (Sprint 39.2).
 *
 * @property int $id
 * @property int|null $bot_conversation_id
 * @property int|null $partner_enquiry_id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $agency_name
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $status
 * @property string $token
 * @property string|null $notes
 */
class DemoBooking extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
