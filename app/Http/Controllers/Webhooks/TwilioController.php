<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Inbox\Channels\WhatsAppChannel;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Messaging\SmsRules;
use App\Domain\Messaging\TwilioClient;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Texts and WhatsApp messages to SoldSolo's number, and delivery reports, from Twilio. */
class TwilioController extends Controller
{
    public function __construct(private readonly TwilioClient $twilio) {}

    public function message(Request $request, Inbox $inbox, WhatsAppChannel $whatsapp): Response
    {
        if (! $this->twilio->validSignature($request->fullUrl(), $request->post(), $request->header('X-Twilio-Signature'))) {
            return response('', 403);
        }
        $from = (string) $request->post('From', '');
        $channel = str_starts_with($from, 'whatsapp:') ? 'whatsapp' : 'sms';
        $mobile = Phone::normalise(str_replace('whatsapp:', '', $from));
        $body = trim((string) $request->post('Body', ''));
        $contacts = Contact::query()->where('mobile', $mobile)->whereNull('merged_into_id');

        if ($mobile === null || $body === '') {
            return $this->twiml();
        }
        if (SmsRules::isStop($body)) {
            (clone $contacts)->update(['sms_opted_out_at' => now(), 'updated_at' => now()]);

            return $this->twiml();
        }
        if (SmsRules::isStart($body)) {
            (clone $contacts)->update(['sms_opted_out_at' => null, 'updated_at' => now()]);
        }
        if ($channel === 'whatsapp') {
            (clone $contacts)->update(['whatsapp_last_inbound_at' => now(), 'updated_at' => now()]);
        }

        $conversation = $this->conversationFor(array_values(array_map('intval', $contacts->pluck('id')->all())));
        if ($conversation === null) {
            Log::info('Twilio: message from a number with no recent conversation', ['channel' => $channel]);

            return $this->twiml();
        }
        $inbox->receive($conversation, $body, $channel, 'contact', ['provider_id' => (string) $request->post('MessageSid', '')]);
        if ($channel === 'whatsapp') {
            try {
                $whatsapp->release($conversation->id);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $this->twiml();
    }

    public function status(Request $request): Response
    {
        if (! $this->twilio->validSignature($request->fullUrl(), $request->post(), $request->header('X-Twilio-Signature'))) {
            return response('', 403);
        }
        $status = (string) $request->post('MessageStatus', '');
        $mapped = match ($status) {
            'delivered', 'read' => 'delivered',
            'failed', 'undelivered' => 'failed',
            default => null,
        };
        if ($mapped !== null) {
            Message::query()->where('provider_id', (string) $request->post('MessageSid', ''))->update([
                'status' => $mapped,
                'error' => $mapped === 'failed' ? 'Not delivered (error '.(string) $request->post('ErrorCode', '?').').' : null,
                'updated_at' => now(),
            ]);
        }

        return response('', 204);
    }

    /**
     * The conversation a text belongs to: the most recent one we texted this number from, else the
     * most recent one with this buyer, in the last 30 days.
     *
     * @param  list<int>  $contactIds
     */
    private function conversationFor(array $contactIds): ?Conversation
    {
        if ($contactIds === []) {
            return null;
        }
        $recent = Conversation::query()->whereIn('contact_id', $contactIds)->where('last_message_at', '>=', now()->subDays(30))->where('status', '!=', 'spam');

        return (clone $recent)->whereHas('messages', fn ($q) => $q->where('direction', 'out')->whereIn('channel', ['sms', 'whatsapp']))->latest('last_message_at')->first()
            ?? $recent->latest('last_message_at')->first();
    }

    private function twiml(): Response
    {
        return response('<?xml version="1.0" encoding="UTF-8"?><Response></Response>', 200, ['Content-Type' => 'text/xml']);
    }
}
