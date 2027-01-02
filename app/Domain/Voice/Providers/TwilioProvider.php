<?php

namespace App\Domain\Voice\Providers;

use App\Domain\Contact\Phone;
use App\Domain\Messaging\TwilioClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Sprint 73.1: Twilio, in its Australian region, as it has worked since Sprint 71.5. */
class TwilioProvider implements PhoneProvider
{
    public function __construct(private readonly TwilioClient $twilio) {}

    public function key(): string
    {
        return 'twilio';
    }

    public function name(): string
    {
        return 'Twilio';
    }

    public function configured(): bool
    {
        return $this->twilio->configured();
    }

    public function sharedNumber(): ?string
    {
        return Phone::normalise((string) config('messaging.voice.shared_number'));
    }

    public function buyNumber(): array
    {
        return $this->twilio->buyVoiceNumber(route('webhooks.twilio.voice'), route('webhooks.twilio.voice.status'), route('webhooks.twilio.messages'));
    }

    public function releaseNumber(string $sid): void
    {
        $this->twilio->releaseNumber($sid);
    }

    public function sendText(string $to, string $from, string $body): string
    {
        return $this->twilio->send(['To' => $to, 'From' => $from, 'Body' => $body])['sid'];
    }

    public function validSignature(Request $request): bool
    {
        return $this->twilio->validSignature($request->fullUrl(), $request->post(), $request->header('X-Twilio-Signature'));
    }

    public function dialSeconds(Request $request): int
    {
        return (int) $request->post('DialCallDuration', 0);
    }

    public function call(Request $request): array
    {
        return [
            'sid' => (string) preg_replace('/[^A-Za-z0-9]/', '', (string) $request->post('CallSid', '')),
            'from' => (string) $request->post('From', ''), 'to' => (string) $request->post('To', ''),
            'digits' => (string) $request->post('Digits', ''), 'speech' => (string) $request->post('SpeechResult', ''),
            'dial_status' => (string) $request->post('DialCallStatus', ''), 'call_status' => (string) $request->post('CallStatus', ''),
            'call_seconds' => (int) $request->post('CallDuration', 0),
        ];
    }

    public function text(Request $request): array
    {
        return ['id' => (string) $request->post('MessageSid', ''), 'from' => (string) $request->post('From', ''), 'to' => (string) $request->post('To', ''), 'body' => trim((string) $request->post('Body', ''))];
    }

    public function check(): array
    {
        if (! $this->configured()) {
            return [['label' => 'Twilio keys', 'ok' => false, 'detail' => 'Add the Account SID and Auth token under Integrations > Text messages.']];
        }
        $sid = (string) config('messaging.twilio.account_sid');
        $base = "https://api.twilio.com/2010-04-01/Accounts/{$sid}"; // reads go to the global API, which the demo lets through
        $checks = [];
        try {
            $account = Http::timeout(15)->withBasicAuth($sid, (string) config('messaging.twilio.auth_token'))->get($base.'.json');
            $checks[] = ['label' => 'Twilio account', 'ok' => $account->successful(), 'detail' => $account->successful() ? (string) $account->json('friendly_name', 'Signed in') : 'Twilio refused the keys ('.$account->status().').'];
            $shared = $this->sharedNumber();
            if ($shared === null) {
                $checks[] = ['label' => 'Shared number', 'ok' => false, 'detail' => 'Add the shared number for private listings.'];
            } else {
                $number = Http::timeout(15)->withBasicAuth($sid, (string) config('messaging.twilio.auth_token'))->get($base.'/IncomingPhoneNumbers.json', ['PhoneNumber' => $shared])->json('incoming_phone_numbers.0');
                $voice = is_array($number) ? (string) ($number['voice_url'] ?? '') : '';
                $sms = is_array($number) ? (string) ($number['sms_url'] ?? '') : '';
                $checks[] = ['label' => 'Shared number '.$shared, 'ok' => is_array($number), 'detail' => is_array($number) ? 'On this Twilio account.' : 'Not found on this Twilio account.'];
                if (is_array($number)) {
                    $checks[] = ['label' => 'Calls to the shared number', 'ok' => str_starts_with($voice, route('webhooks.twilio.voice')), 'detail' => $voice !== '' ? $voice : 'Set "A call comes in" to '.route('webhooks.twilio.voice')];
                    $checks[] = ['label' => 'Texts to the shared number', 'ok' => str_starts_with($sms, route('webhooks.twilio.messages')), 'detail' => $sms !== '' ? $sms : 'Set "A message comes in" to '.route('webhooks.twilio.messages')];
                }
            }
        } catch (Throwable $e) {
            $checks[] = ['label' => 'Twilio account', 'ok' => false, 'detail' => 'Twilio could not be reached.'];
        }

        return $checks;
    }
}
