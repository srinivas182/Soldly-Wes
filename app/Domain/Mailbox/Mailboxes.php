<?php

namespace App\Domain\Mailbox;

use App\Domain\AgentTools\AgentTools;
use App\Domain\Contact\Models\Contact;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The agent's own mailbox (Sprint 33.6). Only emails with people already in the agency's contacts
 * are kept (owner decision 4): the subject and a short preview, on the contact's timeline. The
 * agent can mark a thread private, and can send inbox replies from their own address; answers to
 * those come back into the same conversation.
 */
class Mailboxes
{
    public const KEYS = ['google', 'microsoft'];

    /** How far back the first sync looks. */
    public const BACKFILL_DAYS = 30;

    public function __construct(private readonly AuditLogger $audit) {}

    public function provider(string $key): MailboxProvider
    {
        return match ($key) {
            'google' => app(GmailMailbox::class),
            'microsoft' => app(OutlookMailbox::class),
            default => abort(404),
        };
    }

    /** @param  array{access: string, refresh: string, expires_at: int, email: string|null}  $tokens */
    public function connect(int $agencyId, User $user, string $provider, array $tokens): MailConnection
    {
        $connection = MailConnection::query()->updateOrCreate(['agency_id' => $agencyId, 'user_id' => $user->id], [
            'provider' => $provider, 'account_email' => $tokens['email'], 'tokens' => ['access' => $tokens['access'], 'refresh' => $tokens['refresh'], 'expires_at' => $tokens['expires_at']],
            'status' => 'active', 'last_error' => null, 'synced_through' => null,
        ]);
        $this->audit->log('mailbox.connected', $user, [], ['provider' => $provider, 'agency' => $agencyId], $user);

        return $connection;
    }

    public function disconnect(MailConnection $connection, User $by): void
    {
        $this->audit->log('mailbox.disconnected', $by, [], ['provider' => $connection->provider], $by);
        $connection->delete(); // emails already logged stay on the timeline
    }

    public function forUser(int $agencyId, int $userId): ?MailConnection
    {
        return MailConnection::query()->where('agency_id', $agencyId)->where('user_id', $userId)->first();
    }

    /** Every few minutes: each connected mailbox. */
    public function syncAll(): int
    {
        $count = 0;
        foreach (MailConnection::query()->where('status', 'active')->where(fn ($q) => $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<', now()->subMinutes(4)))->get()
            ->filter(fn (MailConnection $c) => app(AgentTools::class)->enabled($c->agency_id, $c->user_id, 'mailbox')) as $c) {
            $count += $this->sync($c);
        }

        return $count;
    }

    /** Logs new emails with known contacts. Returns how many were logged. */
    public function sync(MailConnection $c): int
    {
        try {
            $this->fresh($c);
            $since = $c->synced_through ?? now()->subDays(self::BACKFILL_DAYS);
            $logged = 0;
            $latest = $since;
            foreach ($this->provider($c->provider)->since($c, $since->copy()->subMinutes(5)) as $m) {
                $logged += $this->log($c, $m);
                $latest = $m['sent_at']->gt($latest) ? $m['sent_at'] : $latest;
            }
            $c->forceFill(['synced_through' => $latest, 'last_synced_at' => now(), 'last_error' => null])->save();

            return $logged;
        } catch (MailboxFailed $e) {
            $c->forceFill(['status' => $e->reconnect ? 'reconnect' : $c->status, 'last_error' => mb_substr($e->getMessage(), 0, 200), 'last_synced_at' => now()])->save();

            return 0;
        }
    }

    /**
     * Sends an inbox reply from the agent's own address, when they connected a mailbox and chose to.
     * Returns the provider's message id, or null to send the usual way.
     */
    public function sendAs(Message $message): ?string
    {
        $conversation = $message->conversation;
        $contact = $conversation?->contact;
        if ($conversation === null || $contact === null || $contact->email === null || $message->sender_kind !== 'user' || $message->sender_user_id === null
            || $conversation->owner_user_id !== null || $conversation->agency_id === null || isset($message->meta['plan_enrolment'])) {
            return null; // private sellers and automated follow-ups go the usual way
        }
        $c = $this->forUser((int) $conversation->agency_id, (int) $message->sender_user_id);
        if ($c === null || $c->status !== 'active' || ! $c->send_from || $c->account_email === null || ! app(AgentTools::class)->enabled($c->agency_id, $c->user_id, 'mailbox')) {
            return null;
        }
        try {
            $this->fresh($c);
            $thread = Message::query()->where('conversation_id', $conversation->id)->whereNotNull('meta->mail_thread')->latest('id')->value('meta');
            $threadId = is_array($thread) && is_string($thread['mail_thread'] ?? null) ? $thread['mail_thread'] : null;
            $subject = is_string($message->meta['subject'] ?? null) ? $message->meta['subject'] : 'Re: '.($conversation->subject ?? 'your enquiry');
            $sent = $this->provider($c->provider)->send($c, $contact->email, (string) $contact->name, $subject, (string) $message->body, $threadId);
        } catch (MailboxFailed $e) {
            $c->forceFill(['status' => $e->reconnect ? 'reconnect' : $c->status, 'last_error' => mb_substr($e->getMessage(), 0, 200)])->save();

            return null; // it still goes, from Soldly's address
        }
        $message->forceFill(['meta' => [...($message->meta ?? []), 'mail_thread' => $sent['thread_id'], 'sent_from' => $c->account_email]])->save();
        $this->store($c, $contact, ['id' => $sent['id'], 'thread_id' => $sent['thread_id'], 'subject' => $subject, 'snippet' => (string) $message->body, 'sent_at' => now()], 'out');

        return 'mail-'.$sent['id'];
    }

    /** Marks a whole thread private (or not): only the agent sees it on the timeline. */
    public function setPrivate(User $user, int $emailId, bool $private): void
    {
        $row = DB::table('contact_emails')->where('id', $emailId)->where('user_id', $user->id)->first(['thread_id', 'provider_id']);
        abort_if($row === null, 404);
        DB::table('contact_emails')->where('user_id', $user->id)
            ->where(fn ($q) => $row->thread_id !== null ? $q->where('thread_id', $row->thread_id) : $q->where('provider_id', $row->provider_id))
            ->update(['private' => $private, 'updated_at' => now()]);
    }

    /**
     * The agent's own email threads with a contact, for marking private.
     *
     * @return list<array{id: int, subject: string, sent_at: string, private: bool}>
     */
    public function threads(int $contactId, int $userId): array
    {
        return array_values(DB::table('contact_emails')->where('contact_id', $contactId)->where('user_id', $userId)->orderByDesc('sent_at')->limit(50)->get(['id', 'thread_id', 'subject', 'sent_at', 'private'])
            ->unique(fn ($r) => $r->thread_id ?? 'id'.$r->id)->take(10)
            ->map(fn ($r) => ['id' => (int) $r->id, 'subject' => (string) ($r->subject ?: '(no subject)'), 'sent_at' => Carbon::parse($r->sent_at)->toIso8601String(), 'private' => (bool) $r->private])->all());
    }

    /** @param  array{id: string, thread_id: string|null, from: string, to: list<string>, subject: string, snippet: string, sent_at: Carbon}  $m */
    private function log(MailConnection $c, array $m): int
    {
        $me = strtolower((string) $c->account_email);
        $out = $m['from'] === $me;
        $others = array_values(array_unique(array_filter($out ? $m['to'] : [$m['from']], fn (string $a) => $a !== '' && $a !== $me)));
        if ($others === []) {
            return 0;
        }
        $contacts = Contact::query()->where('agency_id', $c->agency_id)->whereNull('merged_into_id')->whereIn(DB::raw('lower(email)'), $others)->get();
        $logged = 0;
        foreach ($contacts as $contact) {
            $logged += $this->store($c, $contact, $m, $out ? 'out' : 'in') ? 1 : 0;
        }
        // An answer to a reply the agent sent from their own address goes back into the conversation.
        if (! $out && $m['thread_id'] !== null && $contacts->isNotEmpty()) {
            $this->intoConversation($c, $m, array_values(array_map('intval', $contacts->pluck('id')->all())));
        }

        return $logged;
    }

    /** @param  array{id: string, thread_id: string|null, subject: string, snippet: string, sent_at: Carbon}  $m */
    private function store(MailConnection $c, Contact $contact, array $m, string $direction): bool
    {
        $private = $m['thread_id'] !== null && DB::table('contact_emails')->where('user_id', $c->user_id)->where('thread_id', $m['thread_id'])->where('private', true)->exists();

        return DB::table('contact_emails')->insertOrIgnore([
            'agency_id' => $c->agency_id, 'contact_id' => $contact->id, 'user_id' => $c->user_id, 'mail_connection_id' => $c->id,
            'provider_id' => mb_substr($m['id'], 0, 190), 'thread_id' => $m['thread_id'] !== null ? mb_substr($m['thread_id'], 0, 190) : null, 'direction' => $direction,
            'subject' => mb_substr($m['subject'], 0, 250), 'snippet' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $m['snippet'])), 0, 500),
            'sent_at' => $m['sent_at'], 'private' => $private, 'created_at' => now(), 'updated_at' => now(),
        ]) > 0;
    }

    /**
     * @param  array{id: string, thread_id: string|null}  $m
     * @param  list<int>  $contactIds
     */
    private function intoConversation(MailConnection $c, array $m, array $contactIds): void
    {
        $conversationId = Message::query()->whereIn('conversation_id', Conversation::query()->where('agency_id', $c->agency_id)->whereIn('contact_id', $contactIds)->select('id'))
            ->where('meta->mail_thread', $m['thread_id'])->latest('id')->value('conversation_id');
        $conversation = $conversationId !== null ? Conversation::query()->find((int) $conversationId) : null;
        if ($conversation === null || Message::query()->where('conversation_id', $conversation->id)->where('meta->mail_id', $m['id'])->exists()) {
            return;
        }
        try {
            $body = $this->provider($c->provider)->body($c, $m['id']);
            // Just their answer: drop the quoted history below "On ... wrote:".
            $body = trim((string) preg_replace('/\n(On .{5,200}wrote:|From: .+)\n[\s\S]*$/u', '', $body));
            app(Inbox::class)->receive($conversation, $body !== '' ? $body : '(empty email)', 'email', 'contact', ['mail_id' => $m['id'], 'mail_thread' => $m['thread_id']]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function fresh(MailConnection $c): void
    {
        if ((int) ($c->tokens['expires_at'] ?? 0) < now()->addMinute()->getTimestamp()) {
            $c->forceFill(['tokens' => $this->provider($c->provider)->refresh($c)])->save();
        }
    }
}
