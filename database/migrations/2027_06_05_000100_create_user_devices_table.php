<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 62.2: the browsers and phones each account is signed in on, so people can see them, sign
 * one out, sign out everywhere, trust a device for two-step login, and get a new-device email.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64); // sha256 of the private device cookie; the cookie itself is never stored
            $table->string('browser', 60)->nullable();
            $table->string('platform', 60)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('trusted_until')->nullable(); // two-step login skipped on this device until then
            $table->timestamp('revoked_at')->nullable(); // signed out from another device
            $table->timestamps();
            $table->unique(['user_id', 'token_hash']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('signed_out_everywhere_at')->nullable(); // sessions that began before this are ended
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('signed_out_everywhere_at'));
        Schema::dropIfExists('user_devices');
    }
};
