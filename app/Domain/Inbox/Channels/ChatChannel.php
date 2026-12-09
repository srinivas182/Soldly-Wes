<?php

namespace App\Domain\Inbox\Channels;

use App\Domain\Inbox\Models\Message;

/**
 * Replies to a buyer who wrote in the listing-page chat. The chat shows them straight away; a copy
 * goes by email too, in case they have closed the page.
 */
class ChatChannel implements MessageChannel
{
    public function __construct(private readonly EmailChannel $email) {}

    public function send(Message $message): ?string
    {
        if ($message->conversation?->contact?->email !== null) {
            $this->email->send($message);
        }

        return 'chat-'.$message->id;
    }
}
