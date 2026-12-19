<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 49.6: which release each cell is on and how its wave went, for Admin → Cells. Added columns only
 * (two-step rule): older code ignores them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection($this->directory());
        if ($schema->hasColumn('cells', 'release_tag')) {
            return; // the shared directory is changed once
        }
        $schema->table('cells', function (Blueprint $table): void {
            $table->string('release_tag', 64)->nullable();
            $table->string('release_status', 20)->nullable(); // deploying, watching, live, rolled_back, failed
            $table->string('release_note', 255)->nullable();
            $table->timestamp('released_at')->nullable();
        });
    }

    public function down(): void
    {
        if (config('cell.directory_connection')) {
            return; // never change the shared directory from one cell
        }
        Schema::connection($this->directory())->table('cells', function (Blueprint $table): void {
            $table->dropColumn(['release_tag', 'release_status', 'release_note', 'released_at']);
        });
    }

    private function directory(): ?string
    {
        $name = config('cell.directory_connection');

        return is_string($name) && $name !== '' ? $name : null;
    }
};
