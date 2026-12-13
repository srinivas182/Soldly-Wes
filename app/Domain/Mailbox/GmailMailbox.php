<?php

namespace App\Domain\Mailbox;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/** Gmail through the Gmail API (Sprint 33.6). */
class GmailMailbox extends MailboxProvider
{
    private const API = 'https://gmail.googleapis.com/gmail/v1/users/me';

    public function key(): string
    {
        return 'google';
    }

    public function label(): string
    {
        return 'Gmail';
    }

    public function authUrl(string $state, string $redirect): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->client()['client_id'], 'redirect_uri' => $redirect, 'response_type' => 'code', 'access_type' => 'offline', 'prompt' => 'consent',
            'scope' => 'openid email https://www.googleapis.com/auth/gmail.readonly https://www.googleapis.com/auth/gmail.send', 'state' => $state,
        ]);
    }

    public function exchange(string $code, string $redirect): array
    {
        $tokens = $this->token(['code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => $redirect]);
        $email = Http::withToken($tokens['access'])->timeout(20)->get('https://openidconnect.googleapis.com/v1/userinfo')->json('email');

        return $tokens + ['email' => is_string($email) ? strtolower($email) : null];
    }

    public function since(MailConnection $c, \DateTimeInterface $since): array
    {
        $ids = [];
        $page = null;
        for ($i = 0; $i < 5; $i++) {
            $response = $this->call($c, 'GET', self::API.'/messages', ['q' => 'after:'.$since->getTimestamp().' -in:chats -in:spam -in:trash', 'maxResults' => 100] + ($page !== null ? ['pageToken' => $page] : []));
            foreach ((array) $response->json('messages', []) as $m) {
                $ids[] = (string) $m['id'];
            }
            $page = $response->json('nextPageToken');
            if (! is_string($page)) {
                break;
            }
        }
        $out = [];
        foreach ($ids as $id) {
            $m = $this->call($c, 'GET', self::API.'/messages/'.rawurlencode($id), ['format' => 'metadata', 'metadataHeaders' => ['From', 'To', 'Cc', 'Subject']])->json();
            $headers = [];
            foreach ((array) ($m['payload']['headers'] ?? []) as $h) {
                $headers[strtolower((string) $h['name'])] = (string) $h['value'];
            }
            $out[] = [
                'id' => $id, 'thread_id' => isset($m['threadId']) ? (string) $m['threadId'] : null,
                'from' => self::address($headers['from'] ?? '') ?? '', 'to' => [...self::addresses($headers['to'] ?? ''), ...self::addresses($headers['cc'] ?? '')],
                'subject' => (string) ($headers['subject'] ?? ''), 'snippet' => html_entity_decode((string) ($m['snippet'] ?? ''), ENT_QUOTES),
                'sent_at' => Carbon::createFromTimestampMs((int) ($m['internalDate'] ?? 0)),
            ];
        }
        usort($out, fn (array $a, array $b) => $a['sent_at'] <=> $b['sent_at']);

        return $out;
    }

    public function body(MailConnection $c, string $id): string
    {
        $m = (array) $this->call($c, 'GET', self::API.'/messages/'.rawurlencode($id), ['format' => 'full'])->json();
        $find = function (array $part) use (&$find): ?string {
            if (($part['mimeType'] ?? '') === 'text/plain' && isset($part['body']['data'])) {
                return base64_decode(strtr((string) $part['body']['data'], '-_', '+/')) ?: null;
            }
            foreach ((array) ($part['parts'] ?? []) as $child) {
                if (($text = $find((array) $child)) !== null) {
                    return $text;
                }
            }

            return null;
        };

        return trim($find((array) ($m['payload'] ?? [])) ?? html_entity_decode((string) ($m['snippet'] ?? ''), ENT_QUOTES));
    }

    public function send(MailConnection $c, string $to, string $toName, string $subject, string $body, ?string $threadId): array
    {
        $encode = fn (string $s): string => '=?UTF-8?B?'.base64_encode($s).'?=';
        $raw = implode("\r\n", [
            'From: '.(string) $c->account_email,
            'To: '.($toName !== '' ? $encode($toName).' ' : '').'<'.$to.'>',
            'Subject: '.$encode($subject),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            chunk_split(base64_encode($body)),
        ]);
        $sent = $this->call($c, 'POST', self::API.'/messages/send', [], array_filter(['raw' => rtrim(strtr(base64_encode($raw), '+/', '-_'), '='), 'threadId' => $threadId]));

        return ['id' => (string) $sent->json('id'), 'thread_id' => is_string($sent->json('threadId')) ? (string) $sent->json('threadId') : null];
    }

    protected function tokenUrl(): string
    {
        return 'https://oauth2.googleapis.com/token';
    }

    protected function client(): array
    {
        return ['client_id' => (string) config('calendar.google.client_id'), 'client_secret' => (string) config('calendar.google.client_secret')];
    }
}
