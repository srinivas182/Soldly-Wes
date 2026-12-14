<?php

namespace App\Domain\Academy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One AI simulator role-play (Sprint 41.3).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property string $scenario
 * @property string $difficulty
 * @property array<string, mixed> $persona
 * @property list<array{who: string, text: string}> $turns
 * @property string $status active, finished or failed
 * @property int|null $score
 * @property array<string, mixed>|null $feedback
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 */
class SimSession extends Model
{
    protected $table = 'academy_sim_sessions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['persona' => 'array', 'turns' => 'array', 'feedback' => 'array', 'finished_at' => 'datetime'];
    }

    public function agentTurns(): int
    {
        return count(array_filter($this->turns, fn (array $t) => $t['who'] === 'agent'));
    }
}
