<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** MCS results for HQ: A/B card tests and projects MCS wins (Sprint 35.5). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcs_cards', function (Blueprint $table): void {
            $table->string('ab_group', 20)->nullable()->index(); // versions of one card tested against each other
            $table->timestamp('ab_retired_at')->nullable();      // lost its A/B test
        });
        Schema::create('mcs_projects', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 160);
            $table->unsignedBigInteger('value_cents');
            $table->date('won_on');
            $table->string('source', 10); // card, tailored, referral, other
            $table->string('angle', 40)->nullable();
            $table->foreignId('card_id')->nullable()->constrained('mcs_cards')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();          // the SoldSolo user who became a client
            $table->foreignId('referrer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('won_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcs_projects');
        Schema::table('mcs_cards', function (Blueprint $table): void {
            $table->dropColumn(['ab_group', 'ab_retired_at']);
        });
    }
};
