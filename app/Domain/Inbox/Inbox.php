<?php

namespace App\Domain\Inbox;

use App\Domain\Agency\Models\Agency;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Jobs\SendConversationMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Inbox\Notifications\BuyerMessageReceived;
use App\Domain\Leads\LeadRouter;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Listing\Models\Listing;
use App\Domain\Messaging\MessageUsage;
use App\Domain\Messaging\Segments;
use App\Domain\Messaging\SmsRules;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Trust\BankDetails;
use App\Domain\Trust\TrustSignals;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The unified inbox: every enquiry and message, from every channel, as conversations with buyers.
 * Replies go from SoldSolo so private sellers' own details stay private.
 */
class Inbox
{
    public function __construct(private readonly Contacts $contacts, private readonly Outbox $outbox) {}

    /**
     * Who a listing's conversations belong to: the private seller, or the agency.
     *
     * @return array{agency_id: int|null, owner_user_id: int|null}
     */
    public static function ownerFor(?Listing $listing, ?int $agencyId = null): array
    {
        if ($listing !== null && $listing->seller_id !== null) {
            return ['agency_id' => $listing->agency_id, 'owner_user_id' => $listing->seller_id];
        }

        return ['agency_id' => $listing->agency_id ?? $agencyId, 'owner_user_id' => null];
    }

    /** Every enquiry (listing page, portals, socialrealestate.ai, contact form) starts or joins a conversation. */
    public function fromEnquiry(Enquiry $enquiry, ?Listing $listing): Conversation
    {
        $owner = self::ownerFor($listing, $enquiry->agency_id);
        $contact = $this->contacts->match($owner, $enquiry->name, $enquiry->email, $enquiry->phone, 'enquiry:'.$enquiry->source->value);
        $channel = in_array($enquiry->source, [EnquirySource::Storefront, EnquirySource::SoldSolo, EnquirySource::AiAssistant], true) ? 'web' : 'portal';
        $body = trim((string) $enquiry->message) !== '' ? (string) $enquiry->message : 'Asked about '.($listing?->displayAddress() ?? 'your listing').' (no message).';
        if (($enquiry->meta['documents'] ?? false) === true) {
            $body .= "\n\n(Would like the contract or disclosure documents.)";
        }

        return $this->receive($this->conversationFor($owner, $contact, $listing, $channel === 'portal' ? 'portal' : 'storefront', notifyLead: false), $body, $channel, 'contact', ['source' => $enquiry->source->label()], $enquiry->id, notify: false);
    }

    /**
     * The open conversation with this buyer about this listing, or a new one.
     *
     * @param  array{agency_id: int|null, owner_user_id: int|null}  $owner
     */
    public function conversationFor(array $owner, Contact $contact, ?Listing $listing, string $source = 'storefront', bool $notifyLead = true): Conversation
    {
        $existing = Conversation::query()->where('contact_id', $contact->id)->where('listing_id', $listing?->id)
            ->where('agency_id', $owner['agency_id'])->where('owner_user_id', $owner['owner_user_id'])
            ->where('status', '!=', 'spam')
            ->where('last_message_at', '>=', now()->subDays((int) config('inbox.thread_days', 30)))
            ->latest('id')->first();

        if ($existing !== null) {
            return $existing;
        }
        $conversation = Conversation::query()->create([
            ...$owner,
            'listing_id' => $listing?->id,
            'contact_id' => $contact->id,
            'assigned_to' => $owner['owner_user_id'] === null ? $listing?->lead_agent_id : null,
            'subject' => $listing !== null ? $listing->displayAddress() : 'General enquiry',
            // Nothing to answer until the buyer writes: a booking or an offer taken by phone doesn't
            // put the conversation in "Needs a reply" (Sprint 24.1). receive() opens it.
            'status' => 'waiting',
            'reply_token' => Str::lower(Str::random(24)),
            'last_message_at' => now(),
        ]);
        // A new buyer conversation for an agency goes to the right agent (Sprint 11.1).
        // $notifyLead is false when the caller's own email tells the agent (Sprint 23.2).
        app(LeadRouter::class)->conversation($conversation, $source, $notifyLead);

        return $conversation->refresh();
    }

    /**
     * A message from the buyer.
     *
     * @param  array<string, mixed>  $meta
     */
    public function receive(Conversation $conversation, string $body, string $channel, string $senderKind = 'contact', array $meta = [], ?int $enquiryId = null, bool $notify = true): Conversation
    {
        $message = DB::transaction(function () use ($conversation, $body, $channel, $senderKind, $meta, $enquiryId): Message {
            // Bank details in a message get a scam warning for whoever reads it (Sprint 17.5).
            $meta = BankDetails::found($body) ? [...$meta, 'bank_details' => true] : $meta;
            $message = $conversation->messages()->create([
                'direction' => 'in', 'channel' => $channel, 'body' => mb_substr($body, 0, 20000), 'sender_kind' => $senderKind,
                'enquiry_id' => $enquiryId, 'status' => 'received', 'meta' => $meta ?: null,
            ]);
            $conversation->forceFill([
                'status' => $conversation->status === 'spam' ? 'spam' : 'open',
                'last_channel' => $channel === 'web' || $channel === 'portal' ? 'email' : $channel,
                'waiting_since' => $conversation->waiting_since ?? now(),
                'last_message_at' => now(),
                'nudged_at' => null,
            ])->save();

            return $message;
        });
        $this->outbox->record('conversation', $conversation->id, 'conversation.message_received', ['message_id' => $message->id, 'channel' => $channel], $conversation->agency_id);
        app(TrustSignals::class)->message($message->setRelation('conversation', $conversation));
        if ($notify && $conversation->status !== 'spam') {
            $recipients = $this->recipients($conversation);
            if ($recipients->isNotEmpty()) {
                Notification::send($recipients, new BuyerMessageReceived($conversation, $message));
            }
        }

        return $conversation;
    }

    /**
     * A reply to the buyer, sent from SoldSolo on the chosen channel.
     *
     * Sprint 33.4: an automated message from a follow-up plan ($automated) is sent and logged the
     * same way, but doesn't count as the agent answering: the conversation keeps its place in
     * "needs a reply" and the enquiry still counts as unanswered.
     *
     * @param  array<string, mixed>  $meta
     */
    public function reply(Conversation $conversation, User $by, string $body, ?string $channel = null, string $senderKind = 'user', array $meta = [], bool $automated = false): Message
    {
        $contact = $conversation->contact;
        $channel ??= $conversation->last_channel;
        if ($contact === null) {
            throw ValidationException::withMessages(['body' => 'This buyer is no longer in your contacts.']);
        }
        if ($channel === 'email' && $contact->email === null) {
            throw ValidationException::withMessages(['body' => 'We have no email address for this buyer. Reply by SMS instead.']);
        }
        if (in_array($channel, ['sms', 'whatsapp'], true)) {
            SmsRules::ensureCanText($contact);
            if ($senderKind === 'user' && $conversation->agency_id !== null && ! $automated) {
                app(AgentTools::class)->ensureTextAllowed((int) $conversation->agency_id, $by->id); // the agency's monthly limit per agent (Sprint 33.9)
            }
            app(MessageUsage::class)->ensureAllowed($conversation, Segments::count($body));
        }

        $message = DB::transaction(function () use ($conversation, $by, $body, $channel, $senderKind, $meta, $automated): Message {
            $meta = BankDetails::found($body) ? [...$meta, 'bank_details' => true] : $meta;
            $message = $conversation->messages()->create([
                'direction' => 'out', 'channel' => $channel, 'body' => mb_substr(trim($body), 0, 20000), 'sender_kind' => $senderKind,
                'sender_user_id' => $senderKind === 'user' ? $by->id : null, 'status' => 'queued', 'meta' => $meta !== [] ? $meta : null,
            ]);
            if ($automated) {
                $conversation->forceFill(['last_message_at' => now()])->save();

                return $message;
            }
            $first = $conversation->first_replied_at === null;
            $conversation->forceFill([
                'status' => 'waiting', 'waiting_since' => null, 'nudged_at' => null, 'last_message_at' => now(), 'last_channel' => $channel,
                'first_replied_at' => $conversation->first_replied_at ?? now(),
            ])->save();
            if ($first) {
                Enquiry::acrossAgencies()->whereIn('id', $conversation->messages()->whereNotNull('enquiry_id')->pluck('enquiry_id'))
                    ->whereNull('first_replied_at')->update(['first_replied_at' => now(), 'status' => EnquiryStatus::Replied->value]);
            }

            return $message;
        });
        SendConversationMessage::dispatch($message->id);
        if ($senderKind === 'user' && ! $automated) {
            app(LeadRouter::class)->replied('conversation', $conversation->id);
        }

        return $message;
    }

    /** A note for the team only; never sent to the buyer. */
    public function note(Conversation $conversation, User $by, string $body): Message
    {
        return $conversation->messages()->create([
            'direction' => 'note', 'channel' => 'note', 'body' => mb_substr(trim($body), 0, 5000), 'sender_kind' => 'user', 'sender_user_id' => $by->id, 'status' => 'sent',
        ]);
    }

    public function setStatus(Conversation $conversation, string $status): void
    {
        $conversation->forceFill(['status' => $status, 'waiting_since' => $status === 'open' ? ($conversation->waiting_since ?? now()) : null])->save();
        if ($status === 'spam') {
            Enquiry::acrossAgencies()->whereIn('id', $conversation->messages()->whereNotNull('enquiry_id')->pluck('enquiry_id'))->update(['status' => EnquiryStatus::Spam->value]);
        }
    }

    public function assign(Conversation $conversation, ?int $userId): void
    {
        if ($userId !== null && $conversation->agency_id !== null) {
            $agency = Agency::query()->findOrFail($conversation->agency_id);
            if (! $agency->members()->whereKey($userId)->exists()) {
                throw ValidationException::withMessages(['assigned_to' => 'Choose someone in your team.']);
            }
        }
        $conversation->forceFill(['assigned_to' => $userId])->save();
        LeadAssignment::query()->where('lead_type', 'conversation')->where('lead_id', $conversation->id)->whereNull('first_reply_at')->whereNull('moved_at')
            ->where('user_id', '!=', $userId)->update(['moved_at' => now(), 'moved_to' => $userId, 'move_reason' => 'Reassigned by the team', 'updated_at' => now()]);
    }

    /**
     * Who is told about a new buyer message: the person assigned, the private seller, the
     * listing agent, or the agency's principals.
     *
     * @return Collection<int, User>
     */
    public function recipients(Conversation $conversation): Collection
    {
        if ($conversation->owner_user_id !== null) {
            return User::query()->whereKey($conversation->owner_user_id)->get();
        }
        if ($conversation->assigned_to !== null) {
            return User::query()->whereKey($conversation->assigned_to)->get();
        }
        $agency = $conversation->agency_id !== null ? Agency::query()->find($conversation->agency_id) : null;

        return $agency !== null ? $agency->principals()->values() : collect();
    }

    /** Is this user one of the people who answer this conversation (for replies by email)? */
    public function isTeam(Conversation $conversation, User $user): bool
    {
        if ($conversation->owner_user_id !== null) {
            return $conversation->owner_user_id === $user->id;
        }
        if ($conversation->agency_id === null) {
            return false;
        }

        return Agency::query()->findOrFail($conversation->agency_id)->members()->whereKey($user->id)->wherePivot('status', 'active')->exists();
    }
}
