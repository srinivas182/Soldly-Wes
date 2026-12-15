<?php

namespace App\Domain\Listing\Models;

use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Shared\Outbox\SavesInTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An open home or private inspection time.
 *
 * @property int $id
 * @property int $listing_id
 * @property InspectionType $type
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property int|null $capacity
 * @property int|null $host_user_id
 * @property string|null $notes
 * @property Carbon|null $cancelled_at
 * @property bool $registration_required
 * @property int|null $running_late_minutes
 * @property Carbon|null $followed_up_at
 * @property string|null $safety_token
 * @property bool $bookable a private slot buyers book online, taken by the first booking (Sprint 47.1)
 * @property string|null $window_key slots made together from one window (Sprint 47.1)
 * @property bool $added_by_seller (Sprint 47.1)
 * @property-read Listing|null $listing
 */
class Inspection extends Model
{
    use SavesInTransaction;

    protected $fillable = ['listing_id', 'type', 'starts_at', 'ends_at', 'capacity', 'host_user_id', 'notes', 'cancelled_at', 'registration_required', 'running_late_minutes', 'followed_up_at', 'safety_token', 'bookable', 'window_key', 'added_by_seller'];

    protected function casts(): array
    {
        return [
            'type' => InspectionType::class,
            'bookable' => 'boolean',
            'added_by_seller' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'followed_up_at' => 'datetime',
            'registration_required' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (Inspection $model) => $model->recordListingEvent($model->wasRecentlyCreated ? 'created' : 'saved'));
        static::deleted(fn (Inspection $model) => $model->recordListingEvent('deleted'));
        static::saving(function (Inspection $inspection): void {
            if ($inspection->ends_at->lte($inspection->starts_at)) {
                throw new \InvalidArgumentException('An inspection must end after it starts.');
            }
        });
    }

    /**
     * @return HasMany<InspectionAttendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(InspectionAttendance::class);
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    /**
     * @return HasMany<InspectionBooking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(InspectionBooking::class);
    }

    /** Places left, or null when there is no limit. */
    public function placesLeft(): ?int
    {
        if ($this->capacity === null) {
            return null;
        }
        if ($this->bookable) {
            // A private slot is one booking, however many come with the buyer (Sprint 47.1).
            return max(0, $this->capacity - $this->bookings()->whereIn('status', ['booked', 'attended'])->count());
        }

        return max(0, $this->capacity - (int) $this->bookings()->whereIn('status', ['booked', 'attended'])->sum('people'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_user_id');
    }

    /**
     * @param  Builder<Inspection>  $query
     */
    public function scopeUpcoming(Builder $query): void
    {
        $query->whereNull('cancelled_at')->where('ends_at', '>', now())->orderBy('starts_at');
    }

    private function recordListingEvent(string $action): void
    {
        $listing = Listing::acrossAgencies()->withTrashed()->find($this->listing_id);

        app(Outbox::class)->record('listing', $this->listing_id, 'listing.inspections_changed', ['inspection_id' => $this->id, 'action' => $action], $listing?->agency_id);
    }
}
