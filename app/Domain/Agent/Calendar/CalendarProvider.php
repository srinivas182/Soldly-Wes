<?php

namespace App\Domain\Agent\Calendar;

use App\Domain\Agent\Models\CalendarConnection;
use Illuminate\Support\Carbon;

/**
 * Google Calendar or Microsoft 365 (Sprint 14.4). Calls throw CalendarFailed with a plain message.
 */
interface CalendarProvider
{
    public function key(): string;

    public function label(): string;

    public function configured(): bool;

    public function authUrl(string $state, string $redirect): string;

    /** @return array{access: string, refresh: string, expires_at: int, email: string|null} */
    public function exchange(string $code, string $redirect): array;

    /** @return array{access: string, refresh: string, expires_at: int} */
    public function refresh(CalendarConnection $connection): array;

    /**
     * Events changed since the last sync (or the coming weeks, the first time), and the token for
     * the next sync.
     *
     * @return array{events: list<array{id: string, starts_at: Carbon, ends_at: Carbon, busy: bool, private: bool, title: string|null, cancelled: bool}>, sync_token: string|null}
     */
    public function changes(CalendarConnection $connection): array;

    /** Creates or updates one of SoldSolo's appointments in the calendar; returns its event ID. */
    public function save(CalendarConnection $connection, ?string $eventId, string $title, Carbon $startsAt, Carbon $endsAt, string $location, string $details): string;

    public function delete(CalendarConnection $connection, string $eventId): void;
}
