<?php

namespace App\Domain\Inbox\Channels;

use App\Domain\Inbox\Models\Message;
use App\Domain\Messaging\MessageUsage;
use App\Domain\Messaging\SmsRules;
use App\Domain\Messaging\TwilioClient;
use RuntimeException;

/**
 * WhatsApp through Twilio. Within 24 hours of the buyer's last WhatsApp message any reply can be
 * sent; after that, WhatsApp only allows an approved template, so SoldSolo sends the template
 * ("you have a reply, answer to read it") and holds the reply until the buyer answers.
 */
class WhatsAppChannel implements MessageChannel
{
    public function __construct(private readonly TwilioClient $twilio, private readonly MessageUsage $usage) {}

    public function send(Message $message): ?string
    {
        $conversation = $message->conversation;
        $contact = $conversation?->contact;
        if ($conversation === null || $contact === null) {
            throw new RuntimeException('No buyer for this message.');
        }
        SmsRules::ensureCanText($contact);
        $this->usage->ensureAllowed($conversation, 1);
        $to = 'whatsapp:'.$contact->mobile;
        $from = 'whatsapp:'.config('messaging.twilio.whatsapp_from');
        $open = $contact->whatsapp_last_inbound_at !== null && $contact->whatsapp_last_inbound_at->gt(now()->subHours((int) config('messaging.whatsapp_window_hours', 24)));

        if ($open) {
            $sent = $this->twilio->send(['To' => $to, 'From' => $from, 'Body' => SmsChannel::withSender($message)]);
            $this->usage->record($conversation, 'whatsapp', 1);

            return $sent['sid'];
        }

        $template = (string) config('messaging.twilio.whatsapp_reopen_template');
        if ($template === '') {
            throw new RuntimeException('WhatsApp replies more than 24 hours after the buyer last wrote need an approved template. Reply by SMS or email instead.');
        }
        $who = $conversation->owner_user_id !== null ? 'The seller' : ($message->sender->name ?? 'Your agent');
        $sent = $this->twilio->send(['To' => $to, 'From' => $from, 'ContentSid' => $template,
            'ContentVariables' => (string) json_encode(['1' => $who, '2' => $conversation->subject ?? 'the property'])]);
        $this->usage->record($conversation, 'whatsapp', 1);
        $message->forceFill(['status' => 'held', 'meta' => [...($message->meta ?? []), 'template_sid' => $sent['sid']]])->save();

        return null;
    }

    /** The buyer wrote back: send replies that were waiting for the 24-hour window. */
    public function release(int $conversationId): void
    {
        $held = Message::query()->with('conversation.contact', 'conversation.listing', 'sender')
            ->where('conversation_id', $conversationId)->where('channel', 'whatsapp')->where('status', 'held')->orderBy('id')->get();
        foreach ($held as $message) {
            $message->forceFill(['status' => 'queued'])->save();
            $id = $this->send($message);
            $message->forceFill(['status' => 'sent', 'provider_id' => $id])->save();
        }
    }
}
