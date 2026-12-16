<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 15A.1: one row per Sydney day, so HQ sees real trends instead of "this month" figures.
 * "Now" figures (MRR, counts, active people) are only known on the day itself, so rows filled
 * from history leave them empty rather than guessing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_metrics', function (Blueprint $table) {
            $table->id();
            $table->date('day')->unique();
            $table->boolean('from_history')->default(false);

            // Point in time (null on rows filled from history).
            $table->unsignedBigInteger('mrr_cents')->nullable();
            $table->unsignedInteger('paying_agencies')->nullable();
            $table->unsignedInteger('trialing_agencies')->nullable();
            $table->unsignedInteger('agencies')->nullable();
            $table->unsignedInteger('agents')->nullable();
            $table->unsignedInteger('active_agencies')->nullable();
            $table->unsignedInteger('active_agents')->nullable();
            $table->unsignedInteger('live_listings')->nullable();

            // What happened that day.
            $table->unsignedInteger('new_agencies')->default(0);
            $table->unsignedInteger('new_agents')->default(0);
            $table->unsignedInteger('new_sellers')->default(0);
            $table->unsignedInteger('new_listings')->default(0);
            $table->unsignedInteger('sold')->default(0);
            $table->unsignedInteger('withdrawn')->default(0);
            $table->unsignedInteger('enquiries')->default(0);
            $table->unsignedInteger('offers')->default(0);
            $table->unsignedInteger('subscriptions_cents')->default(0);
            $table->unsignedInteger('packages_cents')->default(0);
            $table->unsignedInteger('website_work_cents')->default(0);
            $table->unsignedInteger('ai_credits_cents')->default(0);
            $table->unsignedInteger('refunds_cents')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_metrics');
    }
};
