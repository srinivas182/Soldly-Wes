<?php

namespace App\Domain\Leads\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something that happened on a prospect: a call, a note, an email, a visit, a stage change.
 *
 * @property int $id
 * @property int $pipeline_deal_id
 * @property int|null $user_id
 * @property string $kind
 * @property string $body
 * @property Carbon $happened_at
 * @property-read User|null $user
 */
class PipelineActivity extends Model
{
    public const KINDS = ['note' => 'Note', 'call' => 'Call', 'email' => 'Email', 'sms' => 'Text message', 'meeting' => 'Meeting', 'appraisal' => 'Appraisal', 'stage' => 'Stage change'];

    protected $fillable = ['pipeline_deal_id', 'user_id', 'kind', 'body', 'happened_at'];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
