<?php

namespace App\Domain\Rental\Models;

use App\Domain\Listing\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An application for one rental home (Sprint 17.3), with a copy of the renter's details as sent.
 *
 * @property int $id
 * @property int $listing_id
 * @property int $rental_applicant_id
 * @property int|null $agency_id
 * @property string $status submitted, shortlisted, approved, declined or withdrawn
 * @property array<string, mixed> $snapshot
 * @property list<int>|null $document_ids
 * @property Carbon|null $move_in_on
 * @property int|null $lease_months
 * @property int|null $rent_per_week
 * @property string|null $message
 * @property bool $id_verified
 * @property Carbon|null $submitted_at
 * @property Carbon|null $decided_at
 * @property int|null $decided_by
 * @property string|null $decision_message
 * @property-read Listing|null $listing
 * @property-read RentalApplicant $applicant
 */
class RentalApplication extends Model
{
    public const STATUSES = ['submitted' => 'Sent', 'shortlisted' => 'Shortlisted', 'approved' => 'Approved', 'declined' => 'Not successful', 'withdrawn' => 'Withdrawn'];

    public const OPEN = ['submitted', 'shortlisted'];

    protected $fillable = ['listing_id', 'rental_applicant_id', 'agency_id', 'status', 'snapshot', 'document_ids', 'move_in_on', 'lease_months', 'rent_per_week', 'message',
        'id_verified', 'submitted_at', 'decided_at', 'decided_by', 'decision_message'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'document_ids' => 'array', 'move_in_on' => 'date', 'id_verified' => 'boolean', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<RentalApplicant, $this> */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(RentalApplicant::class, 'rental_applicant_id');
    }

    /** What the renter sees: never "declined", never the reasons. */
    public function label(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
