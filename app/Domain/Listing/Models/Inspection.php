<?php

namespace App\Domain\Listing\Models;

use App\Domain\Listing\Enums\InspectionType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
 */
class Inspection extends Model
{
    protected $fillable = ['listing_id', 'type', 'starts_at', 'ends_at', 'capacity', 'host_user_id', 'notes', 'cancelled_at'];

    protected function casts(): array
    {
        return [
            'type' => InspectionType::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Inspection $inspection): void {
            if ($inspection->ends_at->lte($inspection->starts_at)) {
                throw new \InvalidArgumentException('An inspection must end after it starts.');
            }
        });
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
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
}
