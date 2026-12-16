<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 15B.2: phones signed in to the app, for push through Firebase Cloud Messaging. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 10); // ios or android
            $table->string('token', 512)->unique();
            $table->string('label', 120)->nullable(); // e.g. "iPhone", shown in Settings
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();
            $table->index('user_id');
        });
        Schema::table('users', function (Blueprint $table) {
            // Which kinds of phone notifications the person wants; null = the defaults (all on).
            $table->json('push_preferences')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('push_preferences'));
        Schema::dropIfExists('device_tokens');
    }
};
