<?php

namespace App\Domain\Inbox\Channels;

use App\Domain\Inbox\Mail\ConversationMessageMail;
use App\Domain\Inbox\Models\Message;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/** Email from SoldSolo, with the conversation's reply address so the buyer's answer threads back. */
class EmailChannel implements MessageChannel
{
    public function send(Message $message): ?string
    {
        $conversation = $message->conversation;
        $email = $conversation?->contact?->email;
        if ($conversation === null || $email === null) {
            throw new RuntimeException('No email address for this buyer.');
        }
        Mail::to($email, $conversation->contact->name)->send(new ConversationMessageMail($message));

        return 'm-'.$message->id;
    }
}
