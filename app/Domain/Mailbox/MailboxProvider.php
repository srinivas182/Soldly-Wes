<?php

namespace App\Domain\Mailbox;

use App\Support\Brand;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Gmail or Microsoft 365 through their own APIs (Sprint 33.6). Uses the same Google and Microsoft
 * apps as calendar sync, with mail permission added: read (to log emails with known contacts) and
 * send (so the agent can send from their own address).
 */
abstract class MailboxProvider
{
    abstract public function key(): string;

    abstract public function label(): string;

    abstract public function authUrl(string $state, string $redirect): string;

    /** @return array{access: string, refresh: string, expires_at: int, email: string|null} */
    abstract public function exchange(string $code, string $redirect): array;

    /**
     * Messages since a time, oldest first.
     *
     * @return list<array{id: string, thread_id: string|null, from: string, to: list<string>, subject: string, snippet: string, sent_at: Carbon}>
     */
    abstract public function since(MailConnection $c, \DateTimeInterface $since): array;

    /** The plain text of one message, for a reply that comes back into a conversation. */
    abstract public function body(MailConnection $c, string $id): string;

    /** @return array{id: string, thread_id: string|null} */
    abstract public function send(MailConnection $c, string $to, string $toName, string $subject, string $body, ?string $threadId): array;

    abstract protected function tokenUrl(): string;

    /** @return array{client_id: string, client_secret: string} */
    abstract protected function client(): array;

    public function configured(): bool
    {
        return $this->client()['client_id'] !== '';
    }

    /** @return array{access: string, refresh: string, expires_at: int} */
    public function refresh(MailConnection $c): array
    {
        $tokens = $this->token(['refresh_token' => (string) ($c->tokens['refresh'] ?? ''), 'grant_type' => 'refresh_token']);
        $tokens['refresh'] = $tokens['refresh'] !== '' ? $tokens['refresh'] : (string) ($c->tokens['refresh'] ?? '');

        return $tokens;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{access: string, refresh: string, expires_at: int}
     */
    protected function token(array $data): array
    {
        try {
            $response = Http::asForm()->timeout(20)->post($this->tokenUrl(), $data + $this->client());
        } catch (Throwable $e) {
            throw new MailboxFailed('Couldn’t reach '.$this->label().': '.mb_substr($e->getMessage(), 0, 120));
        }
        if (! is_string($response->json('access_token'))) {
            throw new MailboxFailed($this->label().' stopped '.Brand::name().'’s access to your mailbox. Connect it again.', reconnect: true);
        }

        return ['access' => (string) $response->json('access_token'), 'refresh' => (string) ($response->json('refresh_token') ?? ''), 'expires_at' => now()->addSeconds((int) $response->json('expires_in', 3600))->getTimestamp()];
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $json
     * @param  array<string, string>  $headers
     */
    protected function call(MailConnection $c, string $method, string $url, array $query = [], ?array $json = null, array $headers = []): Response
    {
        try {
            $request = Http::withToken((string) ($c->tokens['access'] ?? ''))->withHeaders($headers)->acceptJson()->timeout(20);
            $full = $url.($query !== [] ? '?'.http_build_query($query) : '');
            $response = $json !== null ? $request->send($method, $full, ['json' => $json]) : $request->send($method, $full);
        } catch (Throwable $e) {
            throw new MailboxFailed('Couldn’t reach '.$this->label().': '.mb_substr($e->getMessage(), 0, 120));
        }
        if ($response->status() === 401) {
            throw new MailboxFailed($this->label().' stopped '.Brand::name().'’s access to your mailbox. Connect it again.', reconnect: true);
        }
        if ($response->failed()) {
            throw new MailboxFailed($this->label().' said no ('.$response->status().').');
        }

        return $response;
    }

    /** "Name <a@b.c>" or "a@b.c" → "a@b.c" (lower case), or null. */
    public static function address(string $value): ?string
    {
        if (preg_match('/<([^>]+)>/', $value, $m) === 1) {
            $value = $m[1];
        }
        $value = strtolower(trim($value, " \t\"'"));

        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? $value : null;
    }

    /** @return list<string> */
    public static function addresses(string $header): array
    {
        $out = [];
        foreach (preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $header) ?: [] as $part) {
            if (($a = self::address($part)) !== null) {
                $out[] = $a;
            }
        }

        return $out;
    }
}
