<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The MCS partner card, Idea check and Recommend MCS (Sprint 35.3). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcs_cards', function (Blueprint $table): void {
            $table->id();
            $table->string('angle', 40)->default('general'); // the theme it belongs to (Sprint 35.4)
            $table->string('headline', 120);
            $table->string('body', 400);
            $table->string('cta', 40)->default('Book a free call');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('mcs_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('card_id')->nullable()->constrained('mcs_cards')->nullOnDelete();
            $table->string('event', 20); // shown, opened, book_clicked, booked, later, never, idea_check, referral_click, referral_booked
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'event', 'created_at']);
            $table->index(['event', 'created_at']);
        });
        Schema::create('mcs_idea_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('idea');
            $table->json('result')->nullable();
            $table->string('status', 10); // done, blocked, failed
            $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->string('mcs_ref', 12)->nullable()->unique(); // their Recommend MCS link
            $table->timestamp('mcs_opted_out_at')->nullable();   // "Don't show me MCS again"
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['mcs_ref', 'mcs_opted_out_at']);
        });
        Schema::dropIfExists('mcs_idea_checks');
        Schema::dropIfExists('mcs_events');
        Schema::dropIfExists('mcs_cards');
    }
};
