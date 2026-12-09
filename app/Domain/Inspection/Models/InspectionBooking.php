<?php

namespace App\Domain\Inspection\Models;

use App\Domain\Contact\Models\Contact;
use App\Domain\Listing\Models\Inspection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A buyer booked into an open home or private inspection.
 *
 * @property int $id
 * @property int $inspection_id
 * @property int|null $api_client_id booked by a partner (Sprint 13.2)
 * @property int $contact_id
 * @property int|null $conversation_id
 * @property string $status booked, attended, no_show or cancelled
 * @property string $source
 * @property int $people
 * @property string $token
 * @property Carbon|null $reminded_day_at
 * @property Carbon|null $reminded_soon_at
 * @property Carbon $created_at
 * @property-read Inspection|null $inspection
 * @property-read Contact|null $contact
 */
class InspectionBooking extends Model
{
    protected $fillable = ['inspection_id', 'api_client_id', 'contact_id', 'conversation_id', 'status', 'source', 'people', 'token', 'reminded_day_at', 'reminded_soon_at'];

    protected function casts(): array
    {
        return ['reminded_day_at' => 'datetime', 'reminded_soon_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Inspection, $this>
     */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }
}
