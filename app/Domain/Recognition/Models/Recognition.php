<?php

namespace App\Domain\Recognition\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A 15-day recognition (Sprint 42.7): HQ to an agency (kind agency, no user) or the principal to an agent.
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $user_id
 * @property string $kind agency or agent
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property array<string, int> $stats
 * @property string $text
 * @property string|null $note
 * @property int|null $signed_by
 * @property string $status draft or sent
 * @property Carbon|null $sent_at
 * @property-read User|null $user
 * @property-read User|null $signer
 */
class Recognition extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'stats' => 'array', 'sent_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function periodLabel(): string
    {
        return $this->period_start->format('j').'–'.$this->period_end->format('j M Y');
    }
}
