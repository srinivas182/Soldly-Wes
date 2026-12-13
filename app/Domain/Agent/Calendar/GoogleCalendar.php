<?php

namespace App\Domain\Agent\Calendar;

use App\Domain\Agent\Models\CalendarConnection;
use App\Support\Brand;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Google Calendar API v3 (Sprint 14.4). Only the calendar.events scope, plus the account's email. */
class GoogleCalendar implements CalendarProvider
{
    private const API = 'https://www.googleapis.com/calendar/v3';

    public function key(): string
    {
        return 'google';
    }

    public function label(): string
    {
        return 'Google Calendar';
    }

    public function configured(): bool
    {
        return (string) config('calendar.google.client_id') !== '';
    }

    public function authUrl(string $state, string $redirect): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('calendar.google.client_id'), 'redirect_uri' => $redirect, 'response_type' => 'code', 'access_type' => 'offline', 'prompt' => 'consent',
            'scope' => 'openid email https://www.googleapis.com/auth/calendar.events', 'state' => $state,
        ]);
    }

    public function exchange(string $code, string $redirect): array
    {
        $tokens = $this->token(['code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => $redirect]);
        $email = Http::withToken($tokens['access'])->get('https://openidconnect.googleapis.com/v1/userinfo')->json('email');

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
        $events = [];
        $page = null;
        $sync = null;
        do {
            $query = ['singleEvents' => 'true', 'showDeleted' => 'true', 'maxResults' => 250]
                + ($connection->sync_token !== null ? ['syncToken' => $connection->sync_token] : ['timeMin' => now()->subDay()->toRfc3339String(), 'timeMax' => now()->addDays(90)->toRfc3339String()])
                + ($page !== null ? ['pageToken' => $page] : []);
            $response = $this->call($connection, 'GET', '/calendars/'.rawurlencode($connection->calendar_id).'/events', $query);
            if ($response->status() === 410) {
                $connection->sync_token = null; // Google asks for a full sync again

                return $this->changes($connection);
            }
            foreach ((array) $response->json('items', []) as $item) {
                $start = $item['start']['dateTime'] ?? $item['start']['date'] ?? null;
                $end = $item['end']['dateTime'] ?? $item['end']['date'] ?? null;
                $private = in_array($item['visibility'] ?? 'default', ['private', 'confidential'], true);
                $events[] = [
                    'id' => (string) $item['id'], 'cancelled' => ($item['status'] ?? '') === 'cancelled',
                    'starts_at' => $start !== null ? Carbon::parse($start)->utc() : now(), 'ends_at' => $end !== null ? Carbon::parse($end)->utc() : now(),
                    'busy' => ($item['transparency'] ?? 'opaque') !== 'transparent', 'private' => $private,
                    'title' => $private ? null : (isset($item['summary']) ? mb_substr((string) $item['summary'], 0, 200) : null),
                ];
            }
            $page = $response->json('nextPageToken');
            $sync = $response->json('nextSyncToken') ?? $sync;
        } while (is_string($page));

        return ['events' => $events, 'sync_token' => is_string($sync) ? $sync : null];
    }

    public function save(CalendarConnection $connection, ?string $eventId, string $title, Carbon $startsAt, Carbon $endsAt, string $location, string $details): string
    {
        $body = ['summary' => $title, 'location' => $location, 'description' => $details, 'start' => ['dateTime' => $startsAt->toRfc3339String()], 'end' => ['dateTime' => $endsAt->toRfc3339String()],
            'extendedProperties' => ['private' => ['soldly' => '1']]];
        $path = '/calendars/'.rawurlencode($connection->calendar_id).'/events';
        $response = $eventId === null ? $this->call($connection, 'POST', $path, [], $body) : $this->call($connection, 'PATCH', $path.'/'.rawurlencode($eventId), [], $body);

        return (string) ($response->json('id') ?? $eventId ?? '');
    }

    public function delete(CalendarConnection $connection, string $eventId): void
    {
        $this->call($connection, 'DELETE', '/calendars/'.rawurlencode($connection->calendar_id).'/events/'.rawurlencode($eventId));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{access: string, refresh: string, expires_at: int}
     */
    private function token(array $data): array
    {
        try {
            $response = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', $data + ['client_id' => config('calendar.google.client_id'), 'client_secret' => config('calendar.google.client_secret')]);
        } catch (Throwable $e) {
            throw new CalendarFailed('Couldn’t reach Google: '.mb_substr($e->getMessage(), 0, 120));
        }
        if (! is_string($response->json('access_token'))) {
            throw new CalendarFailed('Google stopped '.Brand::name().'’s access to your calendar. Connect it again.', reconnect: $response->json('error') === 'invalid_grant' || $response->clientError());
        }

        return ['access' => (string) $response->json('access_token'), 'refresh' => (string) ($response->json('refresh_token') ?? ''), 'expires_at' => now()->addSeconds((int) $response->json('expires_in', 3600))->getTimestamp()];
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     */
    private function call(CalendarConnection $connection, string $method, string $path, array $query = [], array $body = []): Response
    {
        try {
            $request = Http::withToken((string) ($connection->tokens['access'] ?? ''))->acceptJson()->timeout(20);
            $url = self::API.$path.($query !== [] ? '?'.http_build_query($query) : '');
            $response = $method === 'GET' ? $request->get($url) : $request->send($method, $url, $body !== [] ? ['json' => $body] : []);
        } catch (Throwable $e) {
            throw new CalendarFailed('Couldn’t reach Google: '.mb_substr($e->getMessage(), 0, 120));
        }
        if ($response->status() === 401) {
            throw new CalendarFailed('Google stopped '.Brand::name().'’s access to your calendar. Connect it again.', reconnect: true);
        }
        if ($response->serverError() || $response->status() === 429 || ($response->clientError() && ! in_array($response->status(), [404, 410], true))) {
            throw new CalendarFailed('Google Calendar didn’t respond as expected ('.$response->status().'). '.Brand::name().' tries again shortly.');
        }

        return $response;
    }
}
