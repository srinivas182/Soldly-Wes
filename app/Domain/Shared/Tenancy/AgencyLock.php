<?php

namespace App\Domain\Shared\Tenancy;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The database lock per agency (Sprint 49.2b), a second guard under the agency scope.
 *
 * - on: before each statement in an agency's request that touches an agency table and isn't marked as
 *   across agencies (AgencyScope::ACROSS), the connection is told that agency, and PostgreSQL hides every
 *   other agency's rows; otherwise it is told none. Only changes are sent, so most statements cost nothing.
 * - observe: nothing is limited; statements the lock would limit and that don't filter by agency themselves
 *   are logged once each (channel "agency_lock") for review before switching on.
 */
class AgencyLock
{
    public const TABLES = ['listings', 'enquiries', 'offices', 'agent_profiles', 'agency_portal_accounts'];

    /** @var array<string, true> statements already logged by this process */
    private array $logged = [];

    /** @var array<int, string> the agency each connection was last told, by PDO object */
    private array $told = [];

    /** Looked up each time: the current agency is per request. */
    private function current(): CurrentAgency
    {
        return app(CurrentAgency::class);
    }

    public function mode(): string
    {
        $mode = (string) config('cell.agency_lock', 'off');

        return in_array($mode, ['observe', 'on'], true) ? $mode : 'off';
    }

    public function register(): void
    {
        if ($this->mode() === 'off' || DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        DB::connection()->beforeExecuting(function (string $sql, array $bindings, Connection $connection): void {
            $this->beforeStatement($sql, $connection);
        });
    }

    /** Whether the lock would limit this statement, given the agency the request acts for. */
    public function limits(string $sql): bool
    {
        return $this->current()->has() && ! str_contains($sql, AgencyScope::ACROSS) && self::touchesAgencyTable($sql);
    }

    public static function touchesAgencyTable(string $sql): bool
    {
        return preg_match('/\b(?:from|join|update|into)\s+"?(?:'.implode('|', self::TABLES).')"?(?:\s|$|\))/i', $sql) === 1;
    }

    public function beforeStatement(string $sql, Connection $connection): void
    {
        $limits = $this->limits($sql);

        if ($this->mode() === 'observe') {
            if ($limits && preg_match('/"?agency_id"?\s*(?:=|in\b|is\b)/i', $sql) !== 1) {
                $this->observe($sql);
            }

            return;
        }

        // A pool in transaction mode would carry the setting to other clients: never set it there.
        if (! empty($connection->getConfig('options')[\PDO::ATTR_EMULATE_PREPARES] ?? false)) {
            return;
        }
        $want = $limits ? (string) $this->current()->id() : '';
        $pdo = $connection->getPdo();
        $key = spl_object_id($pdo);
        if (($this->told[$key] ?? '') === $want) {
            return;
        }
        try {
            $pdo->exec("select set_config('soldly.agency_id', ".$pdo->quote($want).', false)');
            $this->told[$key] = $want;
        } catch (Throwable $e) {
            report($e); // e.g. inside a failed transaction; the statement itself will report its own error
        }
    }

    private function observe(string $sql): void
    {
        $key = sha1($sql);
        if (isset($this->logged[$key])) {
            return;
        }
        $this->logged[$key] = true;
        $request = app()->bound('request') ? request() : null;
        Log::channel((string) config('logging.agency_lock_channel', config('logging.default')))->warning('agency_lock.would_limit', [
            'sql' => mb_substr($sql, 0, 2000),
            'route' => $request?->route()?->getName(),
            'agency_id' => $this->current()->id(),
        ]);
    }
}
