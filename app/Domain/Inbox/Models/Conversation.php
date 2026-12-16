<?php

namespace App\Domain\Inbox\Models;

use App\Domain\Cells\Cell;
use App\Domain\Contact\Models\Contact;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One buyer's conversation with an agency or private seller, usually about one listing, across
 * every channel. Owned by the agency (owner_user_id null) or by the private seller.
 *
 * @property int $id
 * @property int|null $agency_id
 * @property int|null $owner_user_id
 * @property int|null $listing_id
 * @property int $contact_id
 * @property int|null $assigned_to
 * @property string $status
 * @property string $last_channel
 * @property string|null $subject
 * @property string $reply_token
 * @property Carbon|null $waiting_since
 * @property Carbon|null $last_message_at
 * @property Carbon|null $first_replied_at
 * @property Carbon|null $nudged_at
 * @property string|null $assistant_state
 * @property string|null $assistant_note
 * @property Carbon|null $bodies_deleted_at
 * @property Carbon|null $created_at
 * @property-read Contact|null $contact
 * @property-read Listing|null $listing
 * @property-read User|null $assignee
 */
class Conversation extends Model
{
    public const STATUSES = ['open' => 'Needs a reply', 'waiting' => 'Waiting on the buyer', 'done' => 'Done', 'spam' => 'Spam'];

    protected $fillable = ['agency_id', 'owner_user_id', 'listing_id', 'contact_id', 'assigned_to', 'status', 'last_channel', 'subject', 'reply_token', 'waiting_since', 'last_message_at', 'first_replied_at', 'nudged_at', 'assistant_state', 'assistant_note', 'bodies_deleted_at'];

    protected function casts(): array
    {
        return ['waiting_since' => 'datetime', 'last_message_at' => 'datetime', 'first_replied_at' => 'datetime', 'nudged_at' => 'datetime', 'bodies_deleted_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** The address a reply email goes to, threading it back here. */
    public function replyAddress(): ?string
    {
        $domain = (string) config('inbox.inbound_domain');

        return $domain !== '' ? "c-{$this->reply_token}".Cell::emailSuffix().'@'.$domain : null;
    }

    /** Minutes the buyer has been waiting for an answer. */
    public function waitingMinutes(): ?int
    {
        return $this->waiting_since?->diffInMinutes(now()) !== null ? (int) floor($this->waiting_since->diffInMinutes(now())) : null;
    }
}
