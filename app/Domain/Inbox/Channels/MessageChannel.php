<?php

namespace App\Domain\Inbox\Channels;

use App\Domain\Inbox\Models\Message;

/** Sends one outgoing message to the buyer. Returns the provider's id, or throws on failure. */
interface MessageChannel
{
    public function send(Message $message): ?string;
}
