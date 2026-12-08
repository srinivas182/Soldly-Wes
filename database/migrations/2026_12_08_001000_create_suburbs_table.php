<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suburbs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('postcode', 4);
            $table->string('state', 3);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('slug', 140)->unique();
            $table->timestamps();

            $table->unique(['name', 'postcode', 'state']);
            $table->index('postcode');
            $table->index(['state', 'name']);
        });

        if ($this->hasPostgis()) {
            DB::statement('ALTER TABLE suburbs ADD COLUMN location geography(Point, 4326)');
            DB::statement('CREATE INDEX suburbs_location_gist ON suburbs USING GIST (location)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('suburbs');
    }

    /** PostGIS is used on PostgreSQL when the extension can be enabled; other drivers use lat/lng only. */
    private function hasPostgis(): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }

        $available = DB::selectOne("select 1 as ok from pg_available_extensions where name = 'postgis'");

        if ($available === null) {
            return false;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS postgis');

        return true;
    }
};
