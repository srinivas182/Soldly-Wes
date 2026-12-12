<?php

namespace App\Domain\Leads\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Who a lead went to, by which rule and why, when the first reply is due, and whether it moved on.
 *
 * @property int $id
 * @property int $agency_id
 * @property string $lead_type conversation | deal
 * @property int $lead_id
 * @property string $source
 * @property int $user_id
 * @property string $rule
 * @property string $reason
 * @property Carbon $assigned_at
 * @property Carbon $due_at
 * @property Carbon|null $first_reply_at
 * @property Carbon|null $moved_at
 * @property int|null $moved_to
 * @property string|null $move_reason
 * @property-read User $user
 */
class LeadAssignment extends Model
{
    protected $fillable = ['agency_id', 'lead_type', 'lead_id', 'source', 'user_id', 'rule', 'reason', 'assigned_at', 'due_at'];

    protected function casts(): array
    {
        return ['assigned_at' => 'datetime', 'due_at' => 'datetime', 'first_reply_at' => 'datetime', 'moved_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * "Why you" and "reply by" for the email that tells an agent about a new buyer conversation,
     * so a separate "New lead" email is not needed (Sprint 23.2, AO-03).
     *
     * @return list<string>
     */
    public static function replyByLines(?int $conversationId, object $notifiable): array
    {
        if ($conversationId === null || ! $notifiable instanceof User) {
            return [];
        }
        $open = self::query()->where('lead_type', 'conversation')->where('lead_id', $conversationId)->where('user_id', $notifiable->id)
            ->whereNull('first_reply_at')->whereNull('moved_at')->latest('id')->first();

        return $open === null ? [] : [
            "Why you: {$open->reason}.",
            'Please reply by '.$open->due_at->copy()->setTimezone('Australia/Sydney')->format('g:ia D j M').', or it moves to the next agent.',
        ];
    }
}
