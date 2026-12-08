<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 4.3: generated brochures, signboard artwork and social images. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_marketing_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);    // brochure | sign | social
            $table->string('variant', 40); // classic, 1200x900, square-just_listed ...
            $table->string('path');
            $table->string('mime_type', 40);
            $table->unsignedInteger('size_bytes')->default(0);
            $table->string('version', 32);  // hash of everything the piece shows
            $table->timestamp('generated_at');
            $table->timestamps();

            $table->unique(['listing_id', 'kind', 'variant']);
        });

        Schema::table('storefronts', function (Blueprint $table) {
            $table->string('brochure_layout', 16)->default('classic');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_marketing_assets');
        Schema::table('storefronts', function (Blueprint $table) {
            $table->dropColumn('brochure_layout');
        });
    }
};
