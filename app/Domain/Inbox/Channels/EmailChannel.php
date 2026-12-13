<?php

namespace App\Domain\Inbox\Channels;

use App\Domain\Inbox\Mail\ConversationMessageMail;
use App\Domain\Inbox\Models\Message;
use App\Domain\Mailbox\Mailboxes;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Email from SoldSolo, with the conversation's reply address so the buyer's answer threads back, or
 * from the agent's own mailbox when they connected one (Sprint 33.6).
 */
class EmailChannel implements MessageChannel
{
    public function send(Message $message): ?string
    {
        $conversation = $message->conversation;
        $email = $conversation?->contact?->email;
        if ($conversation === null || $email === null) {
            throw new RuntimeException('No email address for this buyer.');
        }
        // From the agent's own Gmail or Microsoft 365 when they connected it (Sprint 33.6).
        if (($sent = app(Mailboxes::class)->sendAs($message)) !== null) {
            return $sent;
        }
        Mail::to($email, $conversation->contact->name)->send(new ConversationMessageMail($message));

        return 'm-'.$message->id;
    }
}
