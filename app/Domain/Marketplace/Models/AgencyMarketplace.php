<?php

namespace App\Domain\Marketplace\Models;

use App\Domain\Agency\Models\Agency;
use App\Domain\Geo\Models\Suburb;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * An agency's Get Help settings: where it works, when, whether it is taking jobs, and when a
 * principal accepted the marketplace terms.
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $base_suburb_id
 * @property int|null $radius_km
 * @property array<string, array{0: string, 1: string}|null>|null $availability
 * @property list<string>|null $blocked_dates Y-m-d
 * @property bool $active
 * @property Carbon|null $terms_accepted_at
 * @property int|null $terms_accepted_by
 * @property string|null $full_service_terms
 * @property-read Agency $agency
 * @property-read Suburb|null $baseSuburb
 * @property-read Collection<int, Suburb> $suburbs
 */
class AgencyMarketplace extends Model
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    protected $table = 'agency_marketplace';

    protected $fillable = ['agency_id', 'base_suburb_id', 'radius_km', 'availability', 'blocked_dates', 'active', 'terms_accepted_at', 'terms_accepted_by', 'full_service_terms'];

    protected function casts(): array
    {
        return ['availability' => 'array', 'blocked_dates' => 'array', 'active' => 'boolean', 'terms_accepted_at' => 'datetime', 'radius_km' => 'integer'];
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /**
     * @return BelongsTo<Suburb, $this>
     */
    public function baseSuburb(): BelongsTo
    {
        return $this->belongsTo(Suburb::class, 'base_suburb_id');
    }

    /**
     * @return BelongsToMany<Suburb, $this>
     */
    public function suburbs(): BelongsToMany
    {
        return $this->belongsToMany(Suburb::class, 'agency_marketplace_suburb', 'agency_id', 'suburb_id', 'agency_id');
    }

    /** Whether the agency works at this local date and time (Australia/Sydney wall clock of the property's state is close enough at day level). */
    public function availableAt(Carbon $local): bool
    {
        if (in_array($local->format('Y-m-d'), (array) ($this->blocked_dates ?? []), true)) {
            return false;
        }
        $hours = ($this->availability ?? self::defaultHours())[strtolower($local->format('D'))] ?? null;
        if ($hours === null) {
            return false;
        }
        $time = $local->format('H:i');

        return $time >= $hours[0] && $time < $hours[1];
    }

    /**
     * @return array<string, array{0: string, 1: string}|null>
     */
    public static function defaultHours(): array
    {
        return ['mon' => ['08:00', '18:00'], 'tue' => ['08:00', '18:00'], 'wed' => ['08:00', '18:00'], 'thu' => ['08:00', '18:00'], 'fri' => ['08:00', '18:00'],
            'sat' => ['08:00', '17:00'], 'sun' => null];
    }
}
