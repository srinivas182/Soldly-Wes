<?php

namespace App\Domain\Network\Projects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One lot, apartment or townhouse in a project (Sprint 18.4).
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $stage_id
 * @property string $lot_number
 * @property int|null $bedrooms
 * @property int|null $bathrooms
 * @property int|null $car_spaces
 * @property int|null $internal_m2
 * @property int|null $external_m2
 * @property int|null $land_m2
 * @property string|null $level
 * @property string|null $aspect
 * @property int $price_cents
 * @property string $status available, held, reserved, exchanged, settled, withdrawn
 * @property int|null $held_by
 * @property Carbon|null $held_until
 * @property-read Project $project
 * @property-read Stage|null $stage
 * @property-read User|null $holder
 */
class Lot extends Model
{
    public const STATUSES = ['available' => 'Available', 'held' => 'On hold', 'reserved' => 'Reserved', 'exchanged' => 'Sold (exchanged)', 'settled' => 'Settled', 'withdrawn' => 'Withdrawn'];

    protected $table = 'project_lots';

    protected $fillable = ['project_id', 'stage_id', 'lot_number', 'bedrooms', 'bathrooms', 'car_spaces', 'internal_m2', 'external_m2', 'land_m2', 'level', 'aspect', 'price_cents', 'status'];

    protected function casts(): array
    {
        return ['held_until' => 'datetime', 'price_cents' => 'integer', 'bedrooms' => 'integer', 'bathrooms' => 'integer', 'car_spaces' => 'integer',
            'internal_m2' => 'integer', 'external_m2' => 'integer', 'land_m2' => 'integer'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Stage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    /** @return BelongsTo<User, $this> */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'held_by');
    }

    /** @return array<string, mixed> */
    public function toRow(?int $viewerId = null, bool $showHolder = false): array
    {
        return [
            'id' => $this->id, 'lot_number' => $this->lot_number, 'stage' => $this->stage?->name, 'bedrooms' => $this->bedrooms, 'bathrooms' => $this->bathrooms,
            'car_spaces' => $this->car_spaces, 'internal_m2' => $this->internal_m2, 'external_m2' => $this->external_m2, 'land_m2' => $this->land_m2, 'level' => $this->level,
            'aspect' => $this->aspect, 'price_cents' => $this->price_cents, 'status' => $this->status, 'status_label' => self::STATUSES[$this->status] ?? $this->status,
            'held_until' => $this->held_until?->toIso8601String(), 'mine' => $viewerId !== null && $this->held_by === $viewerId,
            'held_by' => $showHolder ? $this->holder?->name : null,
            'currency' => $this->project->currency, 'country' => $this->project->country, // Sprint 18.5
        ];
    }
}
