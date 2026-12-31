<?php

namespace App\Domain\Listing\Review;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One submission of a listing for approval, with the automatic pre-check results at the time.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $agency_id
 * @property ReviewStatus $status
 * @property list<array{key: string, label: string, passed: bool, detail: string|null}>|null $checks
 * @property string|null $reason
 * @property list<string>|null $portals
 * @property int|null $contact_agent_id
 * @property int|null $submitted_by
 * @property Carbon $submitted_at
 * @property Carbon $due_at
 * @property Carbon|null $reminded_at
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $held_for_contract_at approved, waiting only for the contract bundle (Sprint 17.1)
 * @property int|null $held_by
 * @property list<array{key: string, name: string, quoted_cents: int|null, cents?: int}>|null $extra_portals the seller's extra portals (Sprint 71.3); cents once HQ confirms
 * @property int|null $extra_portals_order_id
 * @property-read Listing $listing
 * @property-read Agency|null $agency
 * @property-read User|null $reviewer
 * @property-read User|null $contactAgent
 */
class ListingReview extends Model
{
    protected $fillable = ['listing_id', 'agency_id', 'status', 'checks', 'reason', 'portals', 'extra_portals', 'extra_portals_order_id', 'contact_agent_id', 'submitted_by', 'submitted_at', 'due_at', 'reminded_at', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return [
            'status' => ReviewStatus::class,
            'checks' => 'array',
            'portals' => 'array',
            'extra_portals' => 'array',
            'submitted_at' => 'datetime',
            'due_at' => 'datetime',
            'reminded_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'held_for_contract_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function contactAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contact_agent_id');
    }

    /**
     * @param  Builder<ListingReview>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', ReviewStatus::Pending);
    }

    public function isOverdue(): bool
    {
        return $this->status === ReviewStatus::Pending && $this->due_at->isPast();
    }

    public function failedChecks(): int
    {
        return count(array_filter($this->checks ?? [], fn (array $c) => ! $c['passed']));
    }
}
