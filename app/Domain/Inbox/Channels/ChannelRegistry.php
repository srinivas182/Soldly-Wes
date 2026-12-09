<?php

namespace App\Domain\Inbox\Channels;

use App\Domain\Messaging\TwilioClient;
use InvalidArgumentException;

/** Picks how a message is sent: email always; SMS and WhatsApp once Twilio is set up. */
class ChannelRegistry
{
    /** @var array<string, class-string<MessageChannel>> */
    private array $channels = ['email' => EmailChannel::class, 'chat' => ChatChannel::class];

    public function __construct(TwilioClient $twilio)
    {
        if ($twilio->configured() && (string) config('messaging.twilio.sms_from') !== '') {
            $this->channels['sms'] = SmsChannel::class;
        }
        if ($twilio->configured() && (string) config('messaging.twilio.whatsapp_from') !== '') {
            $this->channels['whatsapp'] = WhatsAppChannel::class;
        }
    }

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
