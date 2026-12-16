<?php

namespace App\Domain\Cells\Move;

use Illuminate\Support\Facades\DB;

/**
 * The database's tables and foreign keys, read from PostgreSQL (Sprint 49.4), so an agency's records can be
 * found and copied in a safe order without a hand-kept list.
 */
class SchemaGraph
{
    /** Tables never copied: framework and platform-only tables, and the cell directory. */
    public const SKIP = ['migrations', 'jobs', 'job_batches', 'failed_jobs', 'cache', 'cache_locks', 'sessions', 'password_reset_tokens',
        'cells', 'cell_hosts', 'cell_people', 'cell_agencies', 'outbox_events', 'outbox_deliveries', 'audit_logs', 'platform_metrics', 'spatial_ref_sys'];

    /** @var list<string>|null */
    private ?array $tables = null;

    /** @var list<array{table: string, column: string, parent: string, parent_column: string}>|null */
    private ?array $keys = null;

    /** @var array<string, list<string>> */
    private array $columns = [];

    /** @return list<string> */
    public function tables(): array
    {
        return $this->tables ??= array_values(array_diff(
            DB::table('information_schema.tables')->where('table_schema', 'public')->where('table_type', 'BASE TABLE')->orderBy('table_name')->pluck('table_name')->map(fn ($t) => (string) $t)->all(),
            self::SKIP,
        ));
    }

    /**
     * Single-column foreign keys between copied tables.
     *
     * @return list<array{table: string, column: string, parent: string, parent_column: string}>
     */
    public function keys(): array
    {
        if ($this->keys !== null) {
            return $this->keys;
        }
        $rows = DB::select(<<<'SQL'
            select c.conrelid::regclass::text as child, a.attname as col, c.confrelid::regclass::text as parent, pa.attname as pcol
            from pg_constraint c
            join pg_attribute a on a.attrelid = c.conrelid and a.attnum = c.conkey[1]
            join pg_attribute pa on pa.attrelid = c.confrelid and pa.attnum = c.confkey[1]
            where c.contype = 'f' and c.connamespace = 'public'::regnamespace and array_length(c.conkey, 1) = 1
            SQL);
        $tables = array_flip($this->tables());

        return $this->keys = array_values(array_map(
            fn ($r) => ['table' => trim((string) $r->child, '"'), 'column' => (string) $r->col, 'parent' => trim((string) $r->parent, '"'), 'parent_column' => (string) $r->pcol],
            array_filter($rows, fn ($r) => isset($tables[trim((string) $r->child, '"')], $tables[trim((string) $r->parent, '"')])),
        ));
    }

    /** @return list<string> */
    public function columns(string $table): array
    {
        return $this->columns[$table] ??= array_values(array_map('strval', DB::table('information_schema.columns')
            ->where('table_schema', 'public')->where('table_name', $table)->orderBy('ordinal_position')->pluck('column_name')->all()));
    }

    public function hasColumn(string $table, string $column): bool
    {
        return in_array($column, $this->columns($table), true);
    }

    public function nullable(string $table, string $column): bool
    {
        return DB::table('information_schema.columns')->where('table_schema', 'public')->where('table_name', $table)
            ->where('column_name', $column)->value('is_nullable') === 'YES';
    }

    /**
     * Tables in an order where every table comes after the tables its required links point to. Optional links
     * that point to a table coming later (or to the same table) are filled in after every row is in.
     *
     * @return array{order: list<string>, deferred: list<array{table: string, column: string}>}
     */
    public function insertOrder(): array
    {
        $deps = array_fill_keys($this->tables(), []);
        foreach ($this->keys() as $k) {
            if ($k['table'] !== $k['parent'] && ! $this->nullable($k['table'], $k['column'])) {
                $deps[$k['table']][$k['parent']] = true;
            }
        }
        $order = [];
        $remaining = $deps;
        while ($remaining !== []) {
            $ready = array_keys(array_filter($remaining, fn ($parents) => array_diff(array_keys($parents), $order) === []));
            if ($ready === []) {
                $ready = array_keys($remaining); // required links in a loop: cannot happen with real rows; keep going
            }
            sort($ready);
            foreach ($ready as $table) {
                $order[] = $table;
                unset($remaining[$table]);
            }
        }
        $position = array_flip($order);
        $deferred = [];
        foreach ($this->keys() as $k) {
            if ($this->nullable($k['table'], $k['column']) && $position[$k['parent']] >= $position[$k['table']]) {
                $deferred[] = ['table' => $k['table'], 'column' => $k['column']];
            }
        }

        return ['order' => $order, 'deferred' => $deferred];
    }
}
