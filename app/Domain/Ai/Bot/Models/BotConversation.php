<?php

namespace App\Domain\Ai\Bot\Models;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One visitor's chat with Ask Soldly (Sprint 39.2) or an agency's bot (Sprint 39.3).
 *
 * @property int $id
 * @property string $public_id
 * @property string $site main or agency
 * @property int|null $agency_id
 * @property int|null $agent_user_id
 * @property string $bot_name
 * @property list<array{role: string, text: string, at: string}> $messages
 * @property string|null $name
 * @property string|null $email
 * @property string|null $phone
 * @property Carbon|null $consent_at
 * @property string $status
 * @property string|null $outcome
 * @property bool $credit_spent
 * @property array<string, mixed>|null $meta
 * @property string|null $ip_hash
 * @property Carbon $created_at
 * @property-read Agency|null $agency
 */
class BotConversation extends Model
{
    use HasUlids;

    /** A visitor can send this many messages in one conversation. */
    public const MAX_VISITOR_MESSAGES = 25;

    protected $guarded = ['id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return ['messages' => 'array', 'meta' => 'array', 'consent_at' => 'datetime', 'credit_spent' => 'boolean'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function add(string $role, string $text): void
    {
        $this->messages = [...($this->messages ?? []), ['role' => $role, 'text' => $text, 'at' => now()->toIso8601String()]];
    }

    public function visitorMessages(): int
    {
        return count(array_filter($this->messages ?? [], fn (array $m) => $m['role'] === 'visitor'));
    }

    /** The chat as plain text, for an enquiry or an email. */
    public function transcript(): string
    {
        return implode("\n", array_map(fn (array $m) => ($m['role'] === 'visitor' ? 'Visitor' : ($m['role'] === 'bot' ? $this->bot_name : 'Team')).': '.$m['text'], $this->messages ?? []));
    }
}
