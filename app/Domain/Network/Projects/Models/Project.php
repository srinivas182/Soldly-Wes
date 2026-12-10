<?php

namespace App\Domain\Network\Projects\Models;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * An off-the-plan or new development any approved network agent can sell (Sprint 18.4).
 *
 * @property int $id
 * @property int $agency_id
 * @property string $name
 * @property string $slug
 * @property string|null $developer_name
 * @property string $kind apartments, townhouses, house_and_land, land
 * @property string|null $address
 * @property string $suburb_name
 * @property string $state
 * @property string|null $postcode
 * @property string|null $description
 * @property string $status draft, selling, closed
 * @property int $hold_hours
 * @property int $max_holds_per_agent
 * @property string $sell_scope network, selected
 * @property string $commission_type percent, flat
 * @property string $commission_value
 * @property int $paid_on_exchange_percent
 * @property Carbon|null $completion_date
 * @property string|null $hero_path
 * @property string $country AU or US (Sprint 18.5)
 * @property string $currency AUD or USD (Sprint 18.5)
 * @property-read Agency $agency
 */
class Project extends Model
{
    public const KINDS = ['apartments' => 'Apartments', 'townhouses' => 'Townhouses', 'house_and_land' => 'House and land', 'land' => 'Land'];

    protected $guarded = ['id', 'agency_id', 'slug'];

    protected function casts(): array
    {
        return ['hold_hours' => 'integer', 'max_holds_per_agent' => 'integer', 'paid_on_exchange_percent' => 'integer', 'completion_date' => 'date'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return HasMany<Lot, $this> */
    public function lots(): HasMany
    {
        return $this->hasMany(Lot::class)->orderByRaw('length(lot_number)')->orderBy('lot_number');
    }

    /** @return HasMany<Stage, $this> */
    public function stages(): HasMany
    {
        return $this->hasMany(Stage::class)->orderBy('position');
    }

    /** @return HasMany<Reservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** @return HasMany<ProjectDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ProjectDocument::class);
    }

    /** The agent's commission on a lot at this price. */
    public function commissionFor(int $priceCents): int
    {
        return $this->commission_type === 'flat' ? (int) round((float) $this->commission_value * 100) : (int) round($priceCents * (float) $this->commission_value / 100);
    }

    public function heroUrl(): ?string
    {
        return $this->hero_path !== null ? Storage::disk('public')->url($this->hero_path) : null;
    }

    public function path(): string
    {
        return '/projects/'.$this->slug;
    }
}
