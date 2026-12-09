<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 9.2: saved searches and alerts. Richer search criteria, saved homes, a record of every
 * alert sent (so nobody is alerted twice about the same home) and web push subscriptions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buyer_searches', function (Blueprint $table) {
            $table->string('name', 80)->nullable();
            $table->json('channels')->nullable(); // email, push
            $table->unsignedTinyInteger('min_bathrooms')->nullable();
            $table->unsignedTinyInteger('min_car_spaces')->nullable();
            $table->unsignedInteger('min_land_m2')->nullable();
            $table->json('features')->nullable();
            $table->string('keywords', 190)->nullable();
            $table->json('sale_methods')->nullable();
            $table->boolean('private_only')->default(false);
            $table->unsignedSmallInteger('radius_km')->nullable();
            $table->timestamp('last_opened_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('keep_asked_at')->nullable();
        });

        Schema::create('saved_homes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('note', 500)->nullable();
            $table->boolean('notify')->default(true);
            $table->string('last_price', 120)->nullable();
            $table->string('last_status', 20)->nullable();
            $table->string('last_change', 190)->nullable();
            $table->timestamp('last_change_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'listing_id']);
            $table->index('listing_id');
        });

        Schema::create('alert_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('buyer_search_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('saved_home_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // match, price, inspection, status
            $table->unsignedTinyInteger('score')->nullable();
            $table->json('reasons')->nullable();
            $table->string('summary', 190)->nullable();
            $table->string('channel', 10)->nullable(); // instant, daily, weekly
            $table->char('token', 32)->unique();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('pushed_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamp('created_at')->nullable();
            // One alert per search and home: nobody hears about the same home twice.
            $table->unique(['buyer_search_id', 'listing_id']);
            $table->index(['user_id', 'sent_at']);
        });

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->string('p256dh', 120);
            $table->string('auth', 40);
            $table->string('label', 120)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('alert_deliveries');
        Schema::dropIfExists('saved_homes');
        Schema::table('buyer_searches', fn (Blueprint $table) => $table->dropColumn([
            'name', 'channels', 'min_bathrooms', 'min_car_spaces', 'min_land_m2', 'features', 'keywords', 'sale_methods',
            'private_only', 'radius_km', 'last_opened_at', 'last_sent_at', 'keep_asked_at',
        ]));
    }
};
