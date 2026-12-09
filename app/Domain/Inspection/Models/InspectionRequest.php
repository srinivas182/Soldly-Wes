<?php

namespace App\Domain\Inspection\Models;

use App\Domain\Contact\Models\Contact;
use App\Domain\Listing\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A buyer asking for a private inspection.
 *
 * @property int $id
 * @property int $listing_id
 * @property int $contact_id
 * @property int|null $conversation_id
 * @property string $preferred_times
 * @property string $status requested, booked or declined
 * @property int|null $inspection_id
 * @property Carbon|null $mobile_verified_at
 * @property Carbon $created_at
 * @property-read Contact|null $contact
 * @property-read Listing|null $listing
 */
class InspectionRequest extends Model
{
    protected $fillable = ['listing_id', 'contact_id', 'conversation_id', 'preferred_times', 'status', 'inspection_id', 'mobile_verified_at'];

    protected function casts(): array
    {
        return ['mobile_verified_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }
}
