<?php

namespace App\Domain\Sre\Statements;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A month's statement of what Soldly owes socialrealestate.ai (Sprint 32.1).
 *
 * @property int $id
 * @property string $period
 * @property string $status open or closed
 * @property array<string, string>|null $notes
 * @property array<string, mixed>|null $snapshot
 * @property int $owed_cents
 * @property int $referral_cents
 * @property Carbon|null $closed_at
 * @property int|null $closed_by
 */
class SreStatement extends Model
{
    protected $fillable = ['period', 'status', 'notes', 'snapshot', 'owed_cents', 'referral_cents', 'closed_at', 'closed_by'];

    protected function casts(): array
    {
        return ['notes' => 'array', 'snapshot' => 'array', 'owed_cents' => 'integer', 'referral_cents' => 'integer', 'closed_at' => 'datetime'];
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }
}
