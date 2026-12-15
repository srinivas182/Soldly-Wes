<?php

namespace App\Domain\Inspection\Models;

use App\Domain\Contact\Models\Contact;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Someone who came to an inspection: checked in by QR code, on the kiosk, or by the host.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $inspection_id
 * @property int $contact_id
 * @property int|null $booking_id
 * @property string $method qr, kiosk or host
 * @property bool $share_with_seller
 * @property int|null $registered_by the agent who signed them in (Sprint 45.2)
 * @property int|null $enquiry_id the attendee's enquiry on the listing (Sprint 45.2)
 * @property list<string>|null $tags short topics from the agent's note (Sprint 45.3)
 * @property string|null $interest hot, warm or cold
 * @property string|null $notes
 * @property string $feedback_token
 * @property array{opinion?: string, price?: string, comments?: string|null, wants_contract?: bool}|null $feedback
 * @property Carbon|null $feedback_at
 * @property Carbon|null $followed_up_at
 * @property Carbon $checked_in_at
 * @property-read Contact|null $contact
 * @property-read Inspection|null $inspection
 * @property-read Listing|null $listing
 */
class InspectionAttendance extends Model
{
    public const INTEREST = ['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold'];

    protected $fillable = ['listing_id', 'inspection_id', 'contact_id', 'booking_id', 'method', 'share_with_seller', 'interest', 'notes', 'feedback_token', 'feedback', 'feedback_at', 'followed_up_at', 'checked_in_at', 'registered_by', 'enquiry_id', 'tags'];

    protected function casts(): array
    {
        return ['tags' => 'array', 'share_with_seller' => 'boolean', 'feedback' => 'array', 'feedback_at' => 'datetime', 'followed_up_at' => 'datetime', 'checked_in_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> the agent who signed them in */
    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Inspection, $this>
     */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }
}
