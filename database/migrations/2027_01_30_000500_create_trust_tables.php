<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 17.5 and 17.6: scam and fake-buyer protection. */
return new class extends Migration
{
    public function up(): void
    {
        // Facts about a buyer, keyed like ID checks (by email and mobile), so every agency and seller sees them.
        Schema::create('trust_signals', function (Blueprint $table) {
            $table->id();
            $table->string('email_hash', 64)->nullable()->index();
            $table->string('mobile_hash', 64)->nullable()->index();
            $table->string('kind', 30); // disposable_email, virtual_number, overseas_number, offers_far_apart, id_failed, copied_messages
            $table->string('detail', 300)->nullable();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable()->index();
        });
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('risk_level', 8)->nullable(); // low, medium, high
        });
        // Things for SoldSolo's trust team: duplicate listings now; reports from people in 17.6.
        Schema::create('trust_reports', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 24); // duplicate_listing, listing, message, profile
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reporter_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reporter_email', 190)->nullable();
            $table->string('reason', 40)->nullable();
            $table->text('details')->nullable();
            $table->json('evidence')->nullable();
            $table->string('status', 12)->default('open'); // open, actioned, dismissed
            $table->string('action', 20)->nullable(); // warned, suspended, removed
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'kind']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trust_reports');
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn('risk_level'));
        Schema::dropIfExists('trust_signals');
    }
};
