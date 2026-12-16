<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 49.3: the cell directory. Which cell each agency, site address and person is in. Holds no agency
 * data. It lives in this database while there is one cell, and in a shared directory database after that.
 */
return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection($this->directory());

        // Every cell runs this migration; the shared directory is made once.
        $schema->hasTable('cells') || $schema->create('cells', function (Blueprint $table): void {
            $table->string('id', 8)->primary();
            $table->string('name', 80);
            $table->string('internal_url', 255)->nullable(); // how other cells reach it (private network)
            $table->string('status', 20)->default('active'); // active, full (no new agencies), draining
            $table->unsignedSmallInteger('wave')->default(1); // release order (49.6)
            $table->timestamps();
        });
        $schema->hasTable('cell_hosts') || $schema->create('cell_hosts', function (Blueprint $table): void {
            $table->string('host', 255)->primary();
            $table->string('cell_id', 8)->index();
            $table->string('kind', 20); // storefront, domain
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->timestamps();
        });
        $schema->hasTable('cell_people') || $schema->create('cell_people', function (Blueprint $table): void {
            $table->id();
            $table->char('email_hash', 64);
            $table->string('cell_id', 8);
            $table->timestamp('updated_at')->nullable();
            $table->unique(['email_hash', 'cell_id']);
        });
        $schema->hasTable('cell_agencies') || $schema->create('cell_agencies', function (Blueprint $table): void {
            $table->id();
            $table->string('cell_id', 8);
            $table->unsignedBigInteger('agency_id');
            $table->string('name', 255);
            $table->string('slug', 255)->nullable();
            $table->timestamps();
            $table->unique(['cell_id', 'agency_id']);
        });

        DB::connection($this->directory())->table('cells')->insertOrIgnore([
            'id' => '1', 'name' => 'Cell 1', 'status' => 'active', 'wave' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function directory(): ?string
    {
        $name = config('cell.directory_connection');

        return is_string($name) && $name !== '' ? $name : null;
    }

    public function down(): void
    {
        if (config('cell.directory_connection')) {
            return; // never drop the shared directory from one cell
        }
        $schema = Schema::connection($this->directory());
        foreach (['cell_agencies', 'cell_people', 'cell_hosts', 'cells'] as $table) {
            $schema->dropIfExists($table);
        }
    }
};
