<?php

namespace App\Domain\Crm\Connectors;

use App\Domain\Crm\CrmRecord;
use App\Domain\Crm\Models\CrmConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * An in-memory CRM for tests (Sprint 14). Holds records, records every save, and can be told to
 * fail or refuse.
 */
class FakeCrmConnector implements CrmConnector
{
    /** @var array<string, array<string, array{values: array<string, mixed>, updated: Carbon, deleted: bool}>> */
    public array $records = [];

    /** @var list<array{type: string, id: string|null, values: array<string, mixed>}> */
    public array $saves = [];

    /** @var list<array{id: string, name: string, email: string|null}> */
    public array $users = [];

    public ?string $down = null;

    public ?string $refuse = null;

    public int $pageSize = 50;

    private int $next = 1000;

    /** @param  list<string>  $types */
    public function __construct(private readonly string $crmKey = 'vaultre', private readonly array $types = ['contact', 'listing', 'deal', 'note', 'task'], private readonly bool $pushes = true, private readonly int $limit = 1000) {}

    public function key(): string
    {
        return $this->crmKey;
    }

    public function label(): string
    {
        return 'Test CRM';
    }

    public function available(): bool
    {
        return true;
    }

    public function fields(): array
    {
        return [['key' => 'token', 'label' => 'Access token', 'help' => 'From the CRM.', 'secret' => true]];
    }

    public function guide(): ?string
    {
        return null;
    }

    /** @return list<string> */
    public function types(): array
    {
        return $this->types;
    }

    public function pushesChanges(): bool
    {
        return $this->pushes;
    }

    public function hourlyLimit(): int
    {
        return $this->limit;
    }

    /** @param  array<string, mixed>  $values */
    public function put(string $type, string $id, array $values, ?Carbon $updated = null): void
    {
        $this->records[$type][$id] = ['values' => $values, 'updated' => $updated ?? now(), 'deleted' => false];
    }

    public function check(CrmConnection $connection): array
    {
        $this->guard();
        if ($connection->credential('token') === 'bad') {
            throw new CrmRejected('The CRM didn’t accept the access token.');
        }

        return ['account' => 'Harbour Realty (CRM)', 'id' => 'acct-1', 'scopes' => ['contacts', 'properties'], 'missing' => []];
    }

    public function users(CrmConnection $connection): array
    {
        return $this->users;
    }

    public function changes(CrmConnection $connection, string $type, ?string $since, int $page): array
    {
        $this->guard();
        $all = [];
        foreach ($this->records[$type] ?? [] as $id => $r) {
            if ($since === null || $r['updated']->greaterThan(Carbon::parse($since))) {
                $all[] = new CrmRecord($type, (string) $id, $r['values'], $r['updated'], $r['deleted']);
            }
        }
        $slice = array_slice($all, ($page - 1) * $this->pageSize, $this->pageSize);

        return ['records' => $slice, 'more' => count($all) > $page * $this->pageSize];
    }

    public function save(CrmConnection $connection, string $type, ?string $remoteId, array $values): string
    {
        $this->guard();
        if ($this->refuse !== null) {
            throw new CrmRejected($this->refuse);
        }
        $id = $remoteId ?? 'r'.($this->next++);
        $this->saves[] = ['type' => $type, 'id' => $remoteId, 'values' => $values];
        $current = $this->records[$type][$id]['values'] ?? [];
        $this->records[$type][$id] = ['values' => array_merge($current, $values), 'updated' => now(), 'deleted' => false];

        return $id;
    }

    public function count(CrmConnection $connection, string $type): int
    {
        return count(array_filter($this->records[$type] ?? [], fn ($r) => ! $r['deleted']));
    }

    public function webhook(CrmConnection $connection, Request $request): ?array
    {
        if ($request->header('X-Test-Signature') !== 'ok') {
            return null;
        }
        $out = [];
        foreach ((array) $request->input('records', []) as $r) {
            $out[] = new CrmRecord((string) $r['type'], (string) $r['id'], (array) ($r['values'] ?? []), now(), (bool) ($r['deleted'] ?? false));
        }

        return $out;
    }

    private function guard(): void
    {
        if ($this->down !== null) {
            throw new CrmUnavailable($this->down);
        }
    }
}
