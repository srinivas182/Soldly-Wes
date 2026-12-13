<?php

namespace App\Domain\Agency\Move;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An agency moving to Soldly from its old system (Sprint 34.1).
 *
 * @property int $id
 * @property int $agency_id
 * @property string $source
 * @property string|null $source_name
 * @property Carbon|null $old_system_ends_on
 * @property string $status
 * @property array<string, string>|null $checklist
 * @property Carbon|null $went_live_at
 * @property array<string, mixed>|null $go_live_report
 * @property int|null $started_by
 * @property Carbon|null $finished_at
 * @property Carbon|null $reminded_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Agency $agency
 */
class AgencyMove extends Model
{
    protected $fillable = ['agency_id', 'source', 'source_name', 'old_system_ends_on', 'status', 'checklist', 'went_live_at', 'go_live_report', 'started_by', 'finished_at', 'reminded_at'];

    protected function casts(): array
    {
        return ['old_system_ends_on' => 'date', 'checklist' => 'array', 'went_live_at' => 'datetime', 'go_live_report' => 'array', 'finished_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
