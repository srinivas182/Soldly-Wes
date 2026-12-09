<?php

namespace App\Domain\Inbox\Channels;

use InvalidArgumentException;

/** Picks how a message is sent. SMS and WhatsApp arrive in Sprint 6.2. */
class ChannelRegistry
{
    /** @var array<string, class-string<MessageChannel>> */
    private array $channels = ['email' => EmailChannel::class];

    /**
     * @param  class-string<MessageChannel>  $class
     */
    public function register(string $name, string $class): void
    {
        $this->channels[$name] = $class;
    }

    public function for(string $name): MessageChannel
    {
        $class = $this->channels[$name] ?? throw new InvalidArgumentException("No channel for {$name}.");

        return app($class);
    }

    public function has(string $name): bool
    {
        return isset($this->channels[$name]);
    }
}
