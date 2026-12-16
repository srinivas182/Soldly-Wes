<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 49.2b: the database lock per agency, on the tables the agency scope protects.
 *
 * A row is visible when no agency is set for the statement, or when it belongs to that agency; the app
 * (AgencyLock) sets the agency only for statements in an agency's request that are not deliberately across
 * agencies, so the rules match the app's own scope. Row-level security never applies to the tables' owner
 * or a superuser: it takes effect once the app connects as its own role (docs/deploy/cell.md), and until
 * then this changes nothing.
 */
return new class extends Migration
{
    public const TABLES = ['listings', 'enquiries', 'offices', 'agent_profiles', 'agency_portal_accounts'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        $rule = "coalesce(current_setting('soldly.agency_id', true), '') = '' OR agency_id = nullif(current_setting('soldly.agency_id', true), '')::bigint";
        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("DROP POLICY IF EXISTS agency_lock ON {$table}");
            DB::statement("CREATE POLICY agency_lock ON {$table} USING ({$rule}) WITH CHECK ({$rule})");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        foreach (self::TABLES as $table) {
            DB::statement("DROP POLICY IF EXISTS agency_lock ON {$table}");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};
