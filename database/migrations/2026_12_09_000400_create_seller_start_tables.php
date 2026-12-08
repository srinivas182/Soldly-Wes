<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1.4: where each account signed up, single-use sign-in tokens (email links and the
 * hand-over after Google sign-in), and the one-time reminder for unfinished listings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('storefront_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('google_id', 64)->nullable()->unique()->after('email');
            $table->timestamp('listing_reminder_sent_at')->nullable();
        });

        Schema::create('login_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            /** sha256 of the token; the token itself is only ever in the link. */
            $table->string('token_hash', 64)->unique();
            $table->string('purpose', 20);
            $table->string('redirect_to', 255)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::table('listings', function (Blueprint $table) {
            $table->foreignId('price_estimate_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('price_estimate_id');
        });
        Schema::dropIfExists('login_tokens');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('storefront_id');
            $table->dropUnique(['google_id']);
            $table->dropColumn(['google_id', 'listing_reminder_sent_at']);
        });
    }
};
