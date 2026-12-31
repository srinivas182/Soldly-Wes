<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 71.5 (Wes's minutes, point 7): every private seller gets a private number for calls and texts, their own
 * mobile is never shown, and they agree to the Privacy Notice first. HQ sets a monthly limit per package.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_phone_lines', function (Blueprint $table): void {
            $table->string('mode', 20)->default('assistant'); // assistant (AI answers) or private (put through to the seller first)
            $table->unsignedInteger('forwarded_seconds')->default(0);
            $table->unsignedInteger('texts_used')->default(0);
            $table->unsignedInteger('texts_limit')->nullable();
            $table->timestamp('period_starts_at')->nullable();
            $table->string('last_buyer', 20)->nullable(); // where the seller's text replies go
        });
        Schema::table('listings', function (Blueprint $table): void {
            $table->timestamp('privacy_consent_at')->nullable();
        });
        Schema::table('seller_packages', function (Blueprint $table): void {
            $table->unsignedInteger('line_minutes_month')->default(60);
            $table->unsignedInteger('line_texts_month')->default(100);
        });
        // The seller's own mobile is never shown to buyers again.
        DB::table('listings')->whereNotNull('seller_id')->update(['show_seller_phone' => false]);
    }

    public function down(): void
    {
        Schema::table('listing_phone_lines', function (Blueprint $table): void {
            $table->dropColumn(['mode', 'forwarded_seconds', 'texts_used', 'texts_limit', 'period_starts_at', 'last_buyer']);
        });
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropColumn('privacy_consent_at');
        });
        Schema::table('seller_packages', function (Blueprint $table): void {
            $table->dropColumn(['line_minutes_month', 'line_texts_month']);
        });
    }
};
