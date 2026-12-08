<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();

            // Ownership: a private seller, a supporting or full-service agency, or both.
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('seller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('lead_agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('office_id')->nullable()->constrained()->nullOnDelete();

            // What it is.
            $table->string('listing_type', 16);
            $table->string('category', 24);
            $table->string('property_type', 32);
            $table->string('status', 24)->default('draft');
            $table->string('sale_method', 32)->nullable();

            // Where it is.
            $table->string('unit_number', 16)->nullable();
            $table->string('street_number', 16)->nullable();
            $table->string('street_name')->nullable();
            $table->foreignId('suburb_id')->nullable()->constrained()->nullOnDelete();
            $table->string('suburb_name', 100);
            $table->string('state', 3);
            $table->string('postcode', 4);
            $table->boolean('display_street_address')->default(true);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            // How it is described.
            $table->string('headline')->nullable();
            $table->text('description')->nullable();

            // Price. The display text is what buyers see; min/max drive search,
            // matching and price-guide checks.
            $table->string('price_display')->nullable();
            $table->unsignedBigInteger('price_min')->nullable();
            $table->unsignedBigInteger('price_max')->nullable();
            $table->boolean('show_price')->default(true);
            $table->unsignedInteger('rent_per_week')->nullable();
            $table->unsignedInteger('bond')->nullable();

            // Property details.
            $table->unsignedTinyInteger('bedrooms')->nullable();
            $table->unsignedTinyInteger('bathrooms')->nullable();
            $table->unsignedTinyInteger('ensuites')->nullable();
            $table->unsignedTinyInteger('toilets')->nullable();
            $table->unsignedTinyInteger('car_spaces')->nullable();
            $table->unsignedTinyInteger('garages')->nullable();
            $table->unsignedTinyInteger('carports')->nullable();
            $table->decimal('land_area', 12, 2)->nullable();
            $table->string('land_area_unit', 8)->nullable();
            $table->decimal('building_area', 12, 2)->nullable();
            $table->string('building_area_unit', 8)->nullable();
            $table->unsignedSmallInteger('year_built')->nullable();
            $table->decimal('energy_rating', 3, 1)->nullable();
            $table->json('features')->nullable();

            // Dates and results.
            $table->timestamp('auction_at')->nullable();
            $table->date('available_from')->nullable();
            $table->timestamp('listed_at')->nullable();
            $table->timestamp('under_offer_at')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->unsignedBigInteger('sold_price')->nullable();
            $table->boolean('sold_price_disclosed')->default(false);
            $table->timestamp('withdrawn_at')->nullable();

            // Origin and portal identity.
            $table->string('source', 32)->default('soldly');
            $table->string('reaxml_unique_id', 64)->nullable();
            $table->json('external_ids')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['agency_id', 'status']);
            $table->index(['seller_id', 'status']);
            $table->index(['status', 'listing_type', 'category']);
            $table->index(['postcode', 'status']);
            $table->index(['suburb_id', 'status']);
            $table->index(['status', 'price_min', 'price_max']);
            $table->unique(['agency_id', 'reaxml_unique_id']);
        });

        if ($this->hasPostgis()) {
            DB::statement('ALTER TABLE listings ADD COLUMN location geography(Point, 4326)');
            DB::statement('CREATE INDEX listings_location_gist ON listings USING GIST (location)');
        }

        Schema::create('listing_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->string('disk', 32)->nullable();
            $table->string('path')->nullable();
            $table->string('url', 2048)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('caption')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->boolean('is_hero')->default(false);
            $table->boolean('is_digitally_altered')->default(false);
            $table->timestamps();

            $table->index(['listing_id', 'type', 'position']);
        });

        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16)->default('open_home');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->foreignId('host_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['listing_id', 'starts_at']);
            $table->index('starts_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspections');
        Schema::dropIfExists('listing_media');
        Schema::dropIfExists('listings');
    }

    private function hasPostgis(): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }

        return DB::selectOne("select 1 as ok from pg_extension where extname = 'postgis'") !== null;
    }
};
