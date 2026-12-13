<?php

namespace App\Domain\Agent\Calendar;

use App\Domain\Agent\Models\CalendarConnection;
use App\Support\Brand;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Microsoft 365 calendar through Microsoft Graph (Sprint 14.4). Calendars.ReadWrite only. */
class MicrosoftCalendar implements CalendarProvider
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    public function key(): string
    {
        return 'microsoft';
    }

    public function label(): string
    {
        return 'Microsoft 365 (Outlook)';
    }

    public function configured(): bool
    {
        return (string) config('calendar.microsoft.client_id') !== '';
    }

    public function authUrl(string $state, string $redirect): string
    {
        return $this->authority().'/authorize?'.http_build_query([
            'client_id' => config('calendar.microsoft.client_id'), 'redirect_uri' => $redirect, 'response_type' => 'code', 'response_mode' => 'query',
            'scope' => 'offline_access User.Read Calendars.ReadWrite', 'state' => $state,
        ]);
    }

    public function exchange(string $code, string $redirect): array
    {
        $tokens = $this->token(['code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => $redirect]);
        $me = Http::withToken($tokens['access'])->get(self::GRAPH.'/me');
        $email = $me->json('mail') ?? $me->json('userPrincipalName');

        return $tokens + ['email' => is_string($email) ? strtolower($email) : null];
    }

    public function refresh(CalendarConnection $connection): array
    {
        $tokens = $this->token(['refresh_token' => (string) ($connection->tokens['refresh'] ?? ''), 'grant_type' => 'refresh_token']);
        $tokens['refresh'] = $tokens['refresh'] !== '' ? $tokens['refresh'] : (string) ($connection->tokens['refresh'] ?? '');

        return $tokens;
    }

    public function changes(CalendarConnection $connection): array
    {
        $url = $connection->sync_token ?? self::GRAPH.'/me/calendarView/delta?'.http_build_query(['startDateTime' => now()->subDay()->toIso8601String(), 'endDateTime' => now()->addDays(90)->toIso8601String()]);
        $events = [];
        $delta = null;
        while (is_string($url)) {
            $response = $this->call($connection, 'GET', $url);
            foreach ((array) $response->json('value', []) as $item) {
                $private = strtolower((string) ($item['sensitivity'] ?? 'normal')) === 'private';
                $events[] = [
                    'id' => (string) $item['id'], 'cancelled' => isset($item['@removed']) || (bool) ($item['isCancelled'] ?? false),
                    'starts_at' => isset($item['start']['dateTime']) ? Carbon::parse((string) $item['start']['dateTime'], 'UTC') : now(),
                    'ends_at' => isset($item['end']['dateTime']) ? Carbon::parse((string) $item['end']['dateTime'], 'UTC') : now(),
                    'busy' => ! in_array(strtolower((string) ($item['showAs'] ?? 'busy')), ['free', 'workingelsewhere'], true), 'private' => $private,
                    'title' => $private ? null : (isset($item['subject']) ? mb_substr((string) $item['subject'], 0, 200) : null),
                ];
            }
            $url = $response->json('@odata.nextLink');
            $delta = $response->json('@odata.deltaLink') ?? $delta;
        }

        return ['events' => $events, 'sync_token' => is_string($delta) ? $delta : null];
    }

    public function save(CalendarConnection $connection, ?string $eventId, string $title, Carbon $startsAt, Carbon $endsAt, string $location, string $details): string
    {
        $body = ['subject' => $title, 'body' => ['contentType' => 'text', 'content' => $details], 'location' => ['displayName' => $location],
            'start' => ['dateTime' => $startsAt->utc()->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'], 'end' => ['dateTime' => $endsAt->utc()->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC']];
        $response = $eventId === null ? $this->call($connection, 'POST', self::GRAPH.'/me/events', $body) : $this->call($connection, 'PATCH', self::GRAPH.'/me/events/'.rawurlencode($eventId), $body);

        return (string) ($response->json('id') ?? $eventId ?? '');
    }

    public function delete(CalendarConnection $connection, string $eventId): void
    {
        $this->call($connection, 'DELETE', self::GRAPH.'/me/events/'.rawurlencode($eventId));
    }

    private function authority(): string
    {
        return 'https://login.microsoftonline.com/'.config('calendar.microsoft.tenant', 'common').'/oauth2/v2.0';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{access: string, refresh: string, expires_at: int}
     */
    private function token(array $data): array
    {
        try {
            $response = Http::asForm()->timeout(20)->post($this->authority().'/token', $data + ['client_id' => config('calendar.microsoft.client_id'), 'client_secret' => config('calendar.microsoft.client_secret'),
                'scope' => 'offline_access User.Read Calendars.ReadWrite']);
        } catch (Throwable $e) {
            throw new CalendarFailed('Couldn’t reach Microsoft: '.mb_substr($e->getMessage(), 0, 120));
        }
        if (! is_string($response->json('access_token'))) {
            throw new CalendarFailed('Microsoft stopped '.Brand::name().'’s access to your calendar. Connect it again.', reconnect: $response->clientError());
        }

        return ['access' => (string) $response->json('access_token'), 'refresh' => (string) ($response->json('refresh_token') ?? ''), 'expires_at' => now()->addSeconds((int) $response->json('expires_in', 3600))->getTimestamp()];
    }

    /** @param  array<string, mixed>  $body */
    private function call(CalendarConnection $connection, string $method, string $url, array $body = []): Response
    {
        try {
            $request = Http::withToken((string) ($connection->tokens['access'] ?? ''))->withHeaders(['Prefer' => 'outlook.timezone="UTC"'])->acceptJson()->timeout(20);
            $response = $method === 'GET' ? $request->get($url) : $request->send($method, $url, $body !== [] ? ['json' => $body] : []);
        } catch (Throwable $e) {
            throw new CalendarFailed('Couldn’t reach Microsoft: '.mb_substr($e->getMessage(), 0, 120));
        }
        if ($response->status() === 401) {
            throw new CalendarFailed('Microsoft stopped '.Brand::name().'’s access to your calendar. Connect it again.', reconnect: true);
        }
        if ($response->serverError() || $response->status() === 429 || ($response->clientError() && $response->status() !== 404)) {
            throw new CalendarFailed('Your Microsoft calendar didn’t respond as expected ('.$response->status().'). '.Brand::name().' tries again shortly.');
        }

        return $response;
    }
}
