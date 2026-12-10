<?php

namespace App\Domain\Copilot\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One use of the copilot (Sprint 14.5).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property string $feature
 * @property string $status
 * @property bool $counted
 * @property string|null $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property list<array{type: string, label: string, href: string|null}>|null $sources
 * @property string|null $outcome
 * @property string|null $prompt
 * @property string|null $answer
 * @property array<string, mixed>|null $meta
 * @property Carbon $created_at
 */
class CopilotRequest extends Model
{
    public const FEATURES = ['draft' => 'Reply drafts', 'ask' => 'Questions', 'search' => 'Database searches', 'brief' => 'Morning brief', 'notes' => 'Notes after calls', 'follow_ups' => 'Inspection follow-ups', 'offers' => 'Offer summaries'];

    protected $fillable = ['agency_id', 'user_id', 'feature', 'status', 'counted', 'model', 'input_tokens', 'output_tokens', 'sources', 'outcome', 'prompt', 'answer', 'meta'];

    protected function casts(): array
    {
        return ['counted' => 'boolean', 'sources' => 'array', 'meta' => 'array'];
    }
}
