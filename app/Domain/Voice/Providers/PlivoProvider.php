<?php

namespace App\Domain\Voice\Providers;

use App\Domain\Contact\Phone;
use App\Domain\Messaging\PlivoClient;
use Illuminate\Http\Request;
use Throwable;

/** Sprint 73.1: Plivo, the second provider for private sellers' numbers. */
class PlivoProvider implements PhoneProvider
{
    public function __construct(private readonly PlivoClient $plivo) {}

    public function key(): string
    {
        return 'plivo';
    }

    public function name(): string
    {
        return 'Plivo';
    }

    public function configured(): bool
    {
        return $this->plivo->configured();
    }

    public function sharedNumber(): ?string
    {
        return Phone::normalise((string) config('messaging.plivo.shared_number'));
    }

    public function buyNumber(): array
    {
        return $this->plivo->buyNumber();
    }

    public function releaseNumber(string $sid): void
    {
        $this->plivo->releaseNumber($sid);
    }

    public function sendText(string $to, string $from, string $body): string
    {
        return $this->plivo->send($to, $from, $body)['sid'];
    }

    public function validSignature(Request $request): bool
    {
        if ($request->hasHeader('X-Plivo-Signature-V3')) {
            return $this->plivo->validSignature($request->fullUrl(), $request->post(), $request->header('X-Plivo-Signature-V3'), $request->header('X-Plivo-Signature-V3-Nonce'));
        }

        return $this->plivo->validSignatureV2($request->fullUrl(), $request->header('X-Plivo-Signature-V2'), $request->header('X-Plivo-Signature-V2-Nonce'));
    }

    public function dialSeconds(Request $request): int
    {
        return $this->plivo->callSeconds((string) $request->post('DialBLegUUID', ''));
    }

    public function call(Request $request): array
    {
        return [
            'sid' => (string) preg_replace('/[^A-Za-z0-9-]/', '', (string) $request->post('CallUUID', '')),
            'from' => self::plus((string) $request->post('From', '')), 'to' => self::plus((string) $request->post('To', '')),
            'digits' => (string) $request->post('Digits', ''), 'speech' => (string) $request->post('Speech', ''),
            'dial_status' => (string) $request->post('DialStatus', ''),
            'call_status' => $request->post('CallStatus') === 'completed' || $request->filled('HangupCause') ? 'completed' : (string) $request->post('CallStatus', ''),
            'call_seconds' => (int) ($request->post('Duration') ?? $request->post('BillDuration') ?? 0),
        ];
    }

    public function text(Request $request): array
    {
        return ['id' => (string) $request->post('MessageUUID', ''), 'from' => self::plus((string) $request->post('From', '')), 'to' => self::plus((string) $request->post('To', '')), 'body' => trim((string) $request->post('Text', ''))];
    }

    public function check(): array
    {
        if (! $this->configured()) {
            return [['label' => 'Plivo keys', 'ok' => false, 'detail' => 'Add the Auth ID and Auth token.']];
        }
        $checks = [];
        try {
            $account = $this->plivo->account();
            $checks[] = ['label' => 'Plivo account', 'ok' => $account !== null, 'detail' => $account !== null ? (string) ($account['name'] ?? 'Signed in') : 'Plivo refused the keys.'];
            $appId = (string) config('messaging.plivo.app_id');
            $app = $appId !== '' ? $this->plivo->application($appId) : null;
            $answer = (string) ($app['answer_url'] ?? '');
            $message = (string) ($app['message_url'] ?? '');
            $checks[] = ['label' => 'Plivo application', 'ok' => $app !== null, 'detail' => $app !== null ? (string) ($app['app_name'] ?? $appId) : 'Add the application ID (Voice > Applications).'];
            if ($app !== null) {
                $checks[] = ['label' => 'Calls (answer URL)', 'ok' => str_starts_with($answer, route('webhooks.plivo.voice')), 'detail' => $answer !== '' ? $answer : 'Set the answer URL to '.route('webhooks.plivo.voice')];
                $checks[] = ['label' => 'Texts (message URL)', 'ok' => str_starts_with($message, route('webhooks.plivo.messages')), 'detail' => $message !== '' ? $message : 'Set the message URL to '.route('webhooks.plivo.messages')];
            }
            $shared = $this->sharedNumber();
            $number = $shared !== null ? $this->plivo->number($shared) : null;
            $checks[] = ['label' => 'Shared number'.($shared !== null ? ' '.$shared : ''), 'ok' => $number !== null && ($appId === '' || (string) ($number['application'] ?? '') === '' || str_contains((string) ($number['application'] ?? ''), $appId)),
                'detail' => $shared === null ? 'Add the shared number for private listings.' : ($number !== null ? 'On this Plivo account'.(str_contains((string) ($number['application'] ?? ''), $appId) ? ', linked to the application.' : '. Link it to the application.') : 'Not found on this Plivo account.')];
        } catch (Throwable $e) {
            $checks[] = ['label' => 'Plivo account', 'ok' => false, 'detail' => 'Plivo could not be reached.'];
        }

        return $checks;
    }

    private static function plus(string $number): string
    {
        $digits = PlivoClient::bare($number);

        return $digits === '' ? '' : '+'.$digits;
    }
}
