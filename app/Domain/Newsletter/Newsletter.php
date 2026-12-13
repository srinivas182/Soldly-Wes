<?php

namespace App\Domain\Newsletter;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A newsletter: a monthly market update from an agent, or a one-off (Sprint 33.5).
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $user_id
 * @property int|null $created_by
 * @property string $kind
 * @property string|null $period
 * @property string $subject
 * @property list<array<string, mixed>> $blocks
 * @property array{groups?: list<string>, tag?: string|null, everyone?: bool}|null $audience
 * @property string $status
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $sent_at
 * @property array<string, int>|null $metrics
 * @property int|null $approved_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Newsletter extends Model
{
    public const KINDS = ['market_update' => 'Monthly market update', 'one_off' => 'Newsletter'];

    public const GROUPS = ['buyer' => 'Buyers', 'vendor' => 'Vendors', 'other' => 'Others'];

    public const BLOCKS = ['heading', 'text', 'listings', 'button', 'market', 'article'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['blocks' => 'array', 'audience' => 'array', 'metrics' => 'array', 'scheduled_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function editable(): bool
    {
        return in_array($this->status, ['draft', 'scheduled', 'waiting'], true);
    }
}
