<?php

namespace App\Domain\Trust\Models;

use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An item for SoldSolo's trust team (Sprint 17.5 and 17.6): a possible duplicate listing found
 * automatically, or a report from a person about a listing, a message or a profile.
 *
 * @property int $id
 * @property string $kind duplicate_listing, listing, message or profile
 * @property string $subject_type
 * @property int $subject_id
 * @property int|null $listing_id
 * @property int|null $reporter_user_id
 * @property string|null $reporter_email
 * @property string|null $reason
 * @property string|null $details
 * @property array<string, mixed>|null $evidence
 * @property string $status open, actioned or dismissed
 * @property string|null $action warned, suspended or removed
 * @property string|null $decision_note
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property-read Listing|null $listing
 * @property-read User|null $reporter
 */
class TrustReport extends Model
{
    protected $fillable = ['kind', 'subject_type', 'subject_id', 'listing_id', 'reporter_user_id', 'reporter_email', 'reason', 'details', 'evidence', 'status', 'action',
        'decision_note', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['evidence' => 'array', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }
}
