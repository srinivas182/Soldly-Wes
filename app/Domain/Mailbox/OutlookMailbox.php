<?php

namespace App\Domain\Mailbox;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/** Microsoft 365 and Outlook.com through Microsoft Graph (Sprint 33.6). */
class OutlookMailbox extends MailboxProvider
{
    private const API = 'https://graph.microsoft.com/v1.0/me';

    public function key(): string
    {
        return 'microsoft';
    }

    public function label(): string
    {
        return 'Microsoft 365';
    }

    public function authUrl(string $state, string $redirect): string
    {
        return $this->base().'/authorize?'.http_build_query([
            'client_id' => $this->client()['client_id'], 'redirect_uri' => $redirect, 'response_type' => 'code', 'response_mode' => 'query',
            'scope' => 'openid email offline_access User.Read Mail.Read Mail.Send', 'state' => $state,
        ]);
    }

    public function exchange(string $code, string $redirect): array
    {
        $tokens = $this->token(['code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => $redirect]);
        $me = Http::withToken($tokens['access'])->timeout(20)->get(self::API)->json();
        $email = $me['mail'] ?? $me['userPrincipalName'] ?? null;

        return $tokens + ['email' => is_string($email) ? strtolower($email) : null];
    }

    public function since(MailConnection $c, \DateTimeInterface $since): array
    {
        $out = [];
        $url = self::API.'/messages';
        $query = ['$filter' => 'receivedDateTime ge '.Carbon::instance($since)->utc()->format('Y-m-d\TH:i:s\Z'), '$orderby' => 'receivedDateTime asc', '$top' => 100,
            '$select' => 'id,conversationId,subject,bodyPreview,from,toRecipients,ccRecipients,receivedDateTime,isDraft'];
        for ($i = 0; $i < 5 && $url !== null; $i++) {
            $response = $this->call($c, 'GET', $url, $query);
            foreach ((array) $response->json('value', []) as $m) {
                if ((bool) ($m['isDraft'] ?? false)) {
                    continue;
                }
                $to = [];
                foreach ([...(array) ($m['toRecipients'] ?? []), ...(array) ($m['ccRecipients'] ?? [])] as $r) {
                    if (($a = self::address((string) ($r['emailAddress']['address'] ?? ''))) !== null) {
                        $to[] = $a;
                    }
                }
                $out[] = ['id' => (string) $m['id'], 'thread_id' => isset($m['conversationId']) ? (string) $m['conversationId'] : null,
                    'from' => self::address((string) ($m['from']['emailAddress']['address'] ?? '')) ?? '', 'to' => $to,
                    'subject' => (string) ($m['subject'] ?? ''), 'snippet' => (string) ($m['bodyPreview'] ?? ''), 'sent_at' => Carbon::parse((string) ($m['receivedDateTime'] ?? 'now'))->utc()];
            }
            $next = $response->json('@odata.nextLink');
            $url = is_string($next) ? $next : null;
            $query = [];
        }

        return $out;
    }

    public function body(MailConnection $c, string $id): string
    {
        $m = $this->call($c, 'GET', self::API.'/messages/'.rawurlencode($id), ['$select' => 'body,bodyPreview'], null, ['Prefer' => 'outlook.body-content-type="text"'])->json();

        return trim((string) ($m['body']['content'] ?? $m['bodyPreview'] ?? ''));
    }

    public function send(MailConnection $c, string $to, string $toName, string $subject, string $body, ?string $threadId): array
    {
        // A draft first, so we know the message and conversation it becomes; then send it.
        $draft = $this->call($c, 'POST', self::API.'/messages', [], [
            'subject' => $subject, 'body' => ['contentType' => 'Text', 'content' => $body],
            'toRecipients' => [['emailAddress' => array_filter(['address' => $to, 'name' => $toName])]],
        ]);
        $id = (string) $draft->json('id');
        $this->call($c, 'POST', self::API.'/messages/'.rawurlencode($id).'/send');

        return ['id' => $id, 'thread_id' => is_string($draft->json('conversationId')) ? (string) $draft->json('conversationId') : $threadId];
    }

    protected function tokenUrl(): string
    {
        return $this->base().'/token';
    }

    protected function client(): array
    {
        return ['client_id' => (string) config('calendar.microsoft.client_id'), 'client_secret' => (string) config('calendar.microsoft.client_secret')];
    }

    private function base(): string
    {
        return 'https://login.microsoftonline.com/'.config('calendar.microsoft.tenant', 'common').'/oauth2/v2.0';
    }
}
