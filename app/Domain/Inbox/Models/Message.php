<?php

namespace App\Domain\Inbox\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $conversation_id
 * @property string $direction in, out or note
 * @property string $channel web, portal, email, sms, whatsapp or note
 * @property string $body
 * @property string $sender_kind contact, user, ai or system
 * @property int|null $sender_user_id
 * @property int|null $enquiry_id
 * @property string $status
 * @property string|null $provider_id
 * @property string|null $error
 * @property array<string, mixed>|null $meta
 * @property Carbon $created_at
 * @property-read Conversation|null $conversation
 * @property-read User|null $sender
 */
class Message extends Model
{
    public const CHANNELS = ['web' => 'Website', 'chat' => 'Listing chat', 'portal' => 'Portal', 'email' => 'Email', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'note' => 'Note'];

    protected $fillable = ['conversation_id', 'direction', 'channel', 'body', 'sender_kind', 'sender_user_id', 'enquiry_id', 'status', 'provider_id', 'error', 'meta'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }
}
