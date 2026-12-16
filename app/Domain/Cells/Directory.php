<?php

namespace App\Domain\Cells;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The cell directory (Sprint 49.3): which cell each site address, person and agency is in.
 *
 * Each cell writes its own entries as records change (DirectorySync) and the nightly
 * `soldly:cells:directory-sync` repairs anything missed. The router reads it. It holds no agency data:
 * people are kept as a hash of their email address.
 */
class Directory
{
    private const CACHE_SECONDS = 60;

    public function connection(): ConnectionInterface
    {
        $name = config('cell.directory_connection');

        return DB::connection(is_string($name) && $name !== '' ? $name : null);
    }

    public static function emailHash(string $email): string
    {
        return hash('sha256', Str::lower(trim($email)));
    }

    // Writing (this cell's entries) -----------------------------------------------------------------

    public function putHost(string $host, string $kind, ?int $refId = null): void
    {
        $host = Str::lower(rtrim(trim($host), '.'));
        if ($host === '') {
            return;
        }
        $this->connection()->table('cell_hosts')->upsert(
            [['host' => $host, 'cell_id' => Cell::id(), 'kind' => $kind, 'ref_id' => $refId, 'created_at' => now(), 'updated_at' => now()]],
            ['host'], ['cell_id', 'kind', 'ref_id', 'updated_at'],
        );
        Cache::forget($this->hostKey($host));
    }

    public function forgetHost(string $host): void
    {
        $host = Str::lower(rtrim(trim($host), '.'));
        $this->connection()->table('cell_hosts')->where('host', $host)->where('cell_id', Cell::id())->delete();
        Cache::forget($this->hostKey($host));
    }

    /**
     * Records that a person has an account in this cell. With $touch, this cell becomes the one they used
     * last (new accounts, changed emails, a move); the nightly repair doesn't change that order.
     */
    public function putPerson(string $email, bool $touch = true): void
    {
        if (trim($email) === '') {
            return;
        }
        $row = ['email_hash' => self::emailHash($email), 'cell_id' => Cell::id(), 'updated_at' => now()];
        $touch
            ? $this->connection()->table('cell_people')->upsert([$row], ['email_hash', 'cell_id'], ['updated_at'])
            : $this->connection()->table('cell_people')->insertOrIgnore([$row]);
    }

    public function forgetPerson(string $email): void
    {
        $this->connection()->table('cell_people')->where('email_hash', self::emailHash($email))->where('cell_id', Cell::id())->delete();
    }

    public function putAgency(int $agencyId, string $name, ?string $slug): void
    {
        $this->connection()->table('cell_agencies')->upsert(
            [['cell_id' => Cell::id(), 'agency_id' => $agencyId, 'name' => mb_substr($name, 0, 255), 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]],
            ['cell_id', 'agency_id'], ['name', 'slug', 'updated_at'],
        );
    }

    public function forgetAgency(int $agencyId): void
    {
        $this->connection()->table('cell_agencies')->where('cell_id', Cell::id())->where('agency_id', $agencyId)->delete();
    }

    /**
     * Runs a directory write without ever breaking the save that caused it; the nightly sync repairs
     * anything that failed.
     */
    public function quietly(callable $write): void
    {
        try {
            // A savepoint, so a failed write can't spoil a database transaction it runs inside.
            $this->connection()->transaction(fn () => $write());
        } catch (Throwable $e) {
            report($e);
        }
    }

    // Reading -----------------------------------------------------------------------------------------

    /** The cell serving a site address, or null when the directory doesn't know it. */
    public function cellForHost(string $host): ?string
    {
        $host = Str::lower(rtrim(trim($host), '.'));
        $bare = Str::startsWith($host, 'www.') ? Str::after($host, 'www.') : $host;

        $cell = Cache::remember($this->hostKey($host), self::CACHE_SECONDS, fn () => $this->connection()->table('cell_hosts')
            ->whereIn('host', array_unique([$host, $bare]))->orderByRaw('host = ? desc', [$host])->value('cell_id') ?? '');

        return is_string($cell) && $cell !== '' ? $cell : null;
    }

    /**
     * The cells a person has an account in (usually one).
     *
     * @return list<string>
     */
    public function cellsForEmail(string $email): array
    {
        $cells = $this->connection()->table('cell_people')->where('email_hash', self::emailHash($email))
            ->orderByDesc('updated_at')->pluck('cell_id')->all();

        return array_values(array_map(fn ($id) => (string) $id, $cells));
    }

    /**
     * Every cell, keyed by id.
     *
     * @return array<string, object{id: string, name: string, internal_url: ?string, status: string, wave: int}>
     */
    public function cells(): array
    {
        /** @var array<string, object{id: string, name: string, internal_url: ?string, status: string, wave: int}> $cells */
        $cells = Cache::remember('cells:all', self::CACHE_SECONDS, fn () => $this->connection()->table('cells')->orderBy('wave')->orderBy('id')
            ->get(['id', 'name', 'internal_url', 'status', 'wave'])->keyBy('id')->all());

        return $cells;
    }

    /** How this cell reaches another one, or null when it can't. */
    public function internalUrl(string $cell): ?string
    {
        $url = $this->cells()[$cell]->internal_url ?? null;

        return is_string($url) && $url !== '' ? rtrim($url, '/') : null;
    }

    private function hostKey(string $host): string
    {
        return 'cells:host:'.sha1($host);
    }
}
