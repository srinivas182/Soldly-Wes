<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 16.1: the price and speed coach's weekly checks and stale-listing alerts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_coach_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->date('week_starting');
            $table->string('recommendation', 20); // hold, review_price, refresh_listing, add_inspections, get_help, answer_offers
            $table->string('headline', 200);
            $table->json('reasons');
            $table->json('figures');
            $table->json('benchmark');
            $table->string('alert', 10)->nullable(); // stale_21, stale_35
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['listing_id', 'week_starting']);
        });
        Schema::create('listing_coach_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // stale_21, stale_35
            $table->timestamp('created_at')->nullable();
            $table->unique(['listing_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_coach_alerts');
        Schema::dropIfExists('listing_coach_checks');
    }
};
