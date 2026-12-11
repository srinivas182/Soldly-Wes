<?php

namespace App\Domain\Crm\Connectors;

use App\Domain\Crm\CrmRecord;
use App\Domain\Crm\Models\CrmConnection;
use Illuminate\Http\Request;

/**
 * One CRM (Sprint 14). Each call may throw CrmUnavailable (try later) or CrmRejected (tell the
 * agency what to fix).
 */
interface CrmConnector
{
    public function key(): string;

    public function label(): string;

    /** SoldSolo holds its integrator or partner access for this CRM. Without it: "available soon". */
    public function available(): bool;

    /**
     * What the agency enters to connect, and how to find it.
     *
     * @return list<array{key: string, label: string, help: string, secret: bool}>
     */
    public function fields(): array;

    /** Steps the agency follows to get its details from the CRM vendor, when it needs help (or null). */
    public function guide(): ?string;

    /**
     * Record types this CRM can sync.
     *
     * @return list<string>
     */
    public function types(): array;

    /** True when the CRM tells SoldSolo about changes itself; otherwise SoldSolo asks every 5 minutes. */
    public function pushesChanges(): bool;

    /** Calls SoldSolo may make per agency per hour. */
    public function hourlyLimit(): int;

    /**
     * Checks the details: the account's name and ID, what was granted and what's missing.
     *
     * @return array{account: string, id: string|null, scopes: list<string>, missing: list<string>}
     */
    public function check(CrmConnection $connection): array;

    /** @return list<array{id: string, name: string, email: string|null}> */
    public function users(CrmConnection $connection): array;

    /**
     * Records of one type changed since a time (all of them when $since is null), a page at a time.
     *
     * @return array{records: list<CrmRecord>, more: bool}
     */
    public function changes(CrmConnection $connection, string $type, ?string $since, int $page): array;

    /**
     * Creates (no ID) or updates a record with the given fields, and returns its CRM ID.
     *
     * @param  array<string, mixed>  $values
     */
    public function save(CrmConnection $connection, string $type, ?string $remoteId, array $values): string;

    /** How many records of a type the CRM holds, for the re-check. */
    public function count(CrmConnection $connection, string $type): int;

    /**
     * Reads a webhook call: the changed records, or null when the signature is wrong.
     *
     * @return list<CrmRecord>|null
     */
    public function webhook(CrmConnection $connection, Request $request): ?array;
}
