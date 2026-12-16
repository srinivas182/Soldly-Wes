<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 49.1: after copying the database to its new home, compares every table's row count with
 * the old one before the switch. The old database is the `old` connection (OLD_DB_* in .env).
 * Exits with a failure if anything differs, so the move stops.
 */
class CompareDatabases extends Command
{
    protected $signature = 'soldly:db:compare {--from=old : The connection to compare against}';

    protected $description = 'Compare row counts table by table with another database';

    public function handle(): int
    {
        $from = (string) $this->option('from');
        $tables = fn (string $connection) => collect(DB::connection($connection)->select("select tablename from pg_tables where schemaname = 'public' order by tablename"))
            ->pluck('tablename')->map(fn ($t) => (string) $t)->all();
        $here = $tables((string) config('database.default'));
        $there = $tables($from);
        $rows = [];
        $differences = 0;
        foreach (array_unique([...$here, ...$there]) as $table) {
            $a = in_array($table, $here, true) ? (int) DB::table($table)->count() : null;
            $b = in_array($table, $there, true) ? (int) DB::connection($from)->table($table)->count() : null;
            if ($a !== $b) {
                $differences++;
                $rows[] = [$table, $b ?? 'missing', $a ?? 'missing'];
            }
        }
        if ($differences === 0) {
            $this->info('All '.count($here).' tables match.');

            return self::SUCCESS;
        }
        $this->table(['Table', "Old ({$from})", 'New'], $rows);
        $this->error("{$differences} table(s) differ: do not switch over.");

        return self::FAILURE;
    }
}
