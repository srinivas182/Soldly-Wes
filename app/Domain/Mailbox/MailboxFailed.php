<?php

namespace App\Domain\Mailbox;

use RuntimeException;

/** The mailbox provider refused or couldn't be reached. When $reconnect, the agent must connect again. */
class MailboxFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $reconnect = false)
    {
        parent::__construct($message);
    }
}
