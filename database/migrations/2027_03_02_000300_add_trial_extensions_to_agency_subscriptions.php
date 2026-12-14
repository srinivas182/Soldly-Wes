<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** HQ extending one agency's trial, with the reason the agency sees (Sprint 34.4). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agency_subscriptions', function (Blueprint $table): void {
            $table->json('trial_extensions')->nullable();
        });
        Schema::table('agencies', function (Blueprint $table): void {
            $table->timestamp('move_question_answered_at')->nullable(); // "Coming from another system?" answered or skipped at sign-up
        });
    }

    public function down(): void
    {
        Schema::table('agencies', function (Blueprint $table): void {
            $table->dropColumn('move_question_answered_at');
        });
        Schema::table('agency_subscriptions', function (Blueprint $table): void {
            $table->dropColumn('trial_extensions');
        });
    }
};
