<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 72.1: the Property Card, the owner's own record of their home, room by room. Only the owner opens it;
 * its files are encrypted on the private disk (property_card_files).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_cards', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete();
            $table->string('category', 20)->default('residential');
            $table->string('property_type', 40)->default('house');
            $table->string('unit_number', 20)->nullable();
            $table->string('street_number', 20)->nullable();
            $table->string('street_name', 120);
            $table->string('suburb', 80);
            $table->string('state', 3);
            $table->string('postcode', 4);
            $table->unsignedSmallInteger('beds')->nullable();
            $table->unsignedSmallInteger('baths')->nullable();
            $table->unsignedSmallInteger('cars')->nullable();
            $table->decimal('land_m2', 10, 1)->nullable();
            $table->decimal('house_m2', 8, 1)->nullable();
            $table->ulid('front_file_id')->nullable();
            $table->timestamps();
            $table->index('owner_id');
        });

        Schema::create('property_card_rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('property_card_id')->constrained('property_cards')->cascadeOnDelete();
            $table->string('kind', 40);
            $table->string('name', 60)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->decimal('long_m', 5, 2)->nullable();
            $table->decimal('wide_m', 5, 2)->nullable();
            $table->decimal('ceiling_m', 4, 2)->nullable();
            $table->decimal('area_m2', 7, 1)->nullable();
            $table->string('floor', 60)->nullable();
            $table->string('walls', 60)->nullable();
            $table->string('bench', 60)->nullable();
            $table->timestamps();
            $table->index(['property_card_id', 'position']);
        });

        Schema::create('property_card_files', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('property_card_id')->constrained('property_cards')->cascadeOnDelete();
            $table->foreignId('property_card_room_id')->nullable()->constrained('property_card_rooms')->cascadeOnDelete();
            $table->string('kind', 20); // front, photo (72.2), receipt and label (72.3, 72.4)
            $table->string('disk', 40);
            $table->json('paths'); // size => encrypted file path
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_card_files');
        Schema::dropIfExists('property_card_rooms');
        Schema::dropIfExists('property_cards');
    }
};
