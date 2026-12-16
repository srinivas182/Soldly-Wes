<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 49.5: the platform-wide listing index (every cell's published listings, for the main site and for
 * routing portal callbacks) and each cell's daily figures, in the directory database.
 */
return new class extends Migration
{
    private function directory(): ?string
    {
        $name = config('cell.directory_connection');

        return is_string($name) && $name !== '' ? $name : null;
    }

    public function up(): void
    {
        $schema = Schema::connection($this->directory());
        $schema->hasTable('listing_index') || $schema->create('listing_index', function (Blueprint $table): void {
            $table->id();
            $table->string('cell_id', 8);
            $table->unsignedBigInteger('listing_id');
            $table->string('public_id', 40)->nullable()->index();
            $table->unsignedBigInteger('agency_id')->nullable();
            $table->boolean('on_main_site')->default(false);
            $table->string('listing_type', 20);
            $table->string('status', 30);
            $table->string('suburb_name', 120)->nullable();
            $table->string('postcode', 10)->nullable();
            $table->unsignedSmallInteger('bedrooms')->nullable();
            $table->string('property_type', 40)->nullable();
            $table->unsignedBigInteger('price_min')->nullable();
            $table->unsignedBigInteger('price_max')->nullable();
            $table->unsignedInteger('rent_per_week')->nullable();
            $table->timestamp('listed_at')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->json('card')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['cell_id', 'listing_id']);
            $table->index(['on_main_site', 'listing_type', 'status']);
        });
        $schema->hasTable('cell_metrics') || $schema->create('cell_metrics', function (Blueprint $table): void {
            $table->id();
            $table->string('cell_id', 8);
            $table->date('day');
            $table->json('figures');
            $table->timestamp('updated_at')->nullable();
            $table->unique(['cell_id', 'day']);
        });
    }

    public function down(): void
    {
        if ($this->directory() !== null) {
            return;
        }
        Schema::dropIfExists('cell_metrics');
        Schema::dropIfExists('listing_index');
    }
};
