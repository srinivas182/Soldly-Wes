<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1.5: buyer alerts (saved searches). Sprint 9 adds scored matching and instant alerts
 * on top of the same tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buyer_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('storefront_id')->nullable()->constrained()->nullOnDelete();
            /** Empty means any type. */
            $table->json('property_types');
            $table->unsignedBigInteger('min_price')->nullable();
            $table->unsignedBigInteger('max_price')->nullable();
            $table->unsignedTinyInteger('min_bedrooms')->nullable();
            $table->string('frequency', 10)->default('instant');
            $table->string('token', 48)->unique();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();

            $table->index(['confirmed_at', 'stopped_at']);
        });

        Schema::create('buyer_search_suburb', function (Blueprint $table) {
            $table->foreignId('buyer_search_id')->constrained()->cascadeOnDelete();
            $table->foreignId('suburb_id')->constrained()->cascadeOnDelete();
            $table->primary(['buyer_search_id', 'suburb_id']);
            $table->index('suburb_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buyer_search_suburb');
        Schema::dropIfExists('buyer_searches');
    }
};
