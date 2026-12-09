<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 11.5: automatic vendor reports for agency listings. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_report_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('frequency', 12)->default('weekly'); // weekly, fortnightly, off
            $table->json('recipients')->nullable(); // [{name, email}]
            $table->date('held_until')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('note_written_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();
        });
        Schema::table('seller_reports', function (Blueprint $table) {
            $table->text('agent_note')->nullable();
            $table->json('sent_to')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('seller_reports', fn (Blueprint $table) => $table->dropColumn(['agent_note', 'sent_to']));
        Schema::dropIfExists('vendor_report_settings');
    }
};
