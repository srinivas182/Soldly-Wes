<?php

namespace App\Domain\Inbox\Channels;

use App\Domain\Inbox\Models\Message;
use App\Domain\Messaging\AgentNumbers;
use App\Domain\Messaging\MessageUsage;
use App\Domain\Messaging\Segments;
use App\Domain\Messaging\SmsRules;
use App\Domain\Messaging\TwilioClient;
use App\Domain\Voice\PrivateLines;
use App\Support\Brand;
use RuntimeException;

/**
 * Two-way SMS from SoldSolo's number. Each text names who it is from (Spam Act 2003), and the
 * buyer's replies come back to the same conversation.
 */
class SmsChannel implements MessageChannel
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
        $body = self::withSender($message);
        $segments = Segments::count($body);
        $this->usage->ensureAllowed($conversation, $segments);

        // Sprint 73.2: a private seller's reply goes from the listing's private number, so the buyer's answer comes back to it.
        $line = app(PrivateLines::class)->lineFor($conversation);
        $sent = $line !== null
            ? ['sid' => app(PrivateLines::class)->reply($line, (string) $contact->mobile, $body)]
            : $this->twilio->send(['To' => (string) $contact->mobile, 'From' => app(AgentNumbers::class)->from($message), 'Body' => $body]);
        $this->usage->record($conversation, 'sms', $segments);
        $message->forceFill(['meta' => [...($message->meta ?? []), 'segments' => $segments]])->save();

        return $sent['sid'];
    }

    /** "– Kate, seller of 12 Harbour St (SoldSolo)" so the buyer knows who is texting. */
    public static function withSender(Message $message): string
    {
        $conversation = $message->conversation;
        $listing = $conversation?->listing;
        $who = match (true) {
            $message->sender_kind === 'ai' => 'AI assistant',
            $conversation?->owner_user_id !== null => 'Seller of '.($listing !== null ? trim($listing->street_number.' '.$listing->street_name) ?: $listing->suburb_name : 'the property'),
            default => $message->sender->name ?? 'Your agent',
        };

        return rtrim($message->body)."\n– {$who} (".Brand::name().')';
    }
}
