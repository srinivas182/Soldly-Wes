<?php

namespace App\Domain\Agent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An agent's share of the agency's commission, set by the principal, from a date (Sprint 14.4).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property string $percent
 * @property Carbon $from_date
 * @property int|null $set_by
 */
class CommissionSplit extends Model
{
    protected $fillable = ['agency_id', 'user_id', 'percent', 'from_date', 'set_by'];

    protected function casts(): array
    {
        return ['from_date' => 'date'];
    }
}
