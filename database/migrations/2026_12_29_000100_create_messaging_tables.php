<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 6.2: SMS and WhatsApp opt-outs and usage. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->timestamp('sms_opted_out_at')->nullable(); // replied STOP: no SMS or WhatsApp at all
            $table->timestamp('whatsapp_last_inbound_at')->nullable();
        });

        // One row per owner, month and channel: what was sent, and what was billed beyond the allowance.
        Schema::create('message_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->string('period', 7); // 2026-12
            $table->string('channel', 10);
            $table->unsignedInteger('messages')->default(0);
            $table->unsignedInteger('segments')->default(0);
            $table->unsignedInteger('billed_segments')->default(0);
            $table->string('stripe_invoice_item', 60)->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'owner_user_id', 'listing_id', 'period', 'channel'], 'message_usage_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_usage');
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn(['sms_opted_out_at', 'whatsapp_last_inbound_at']));
    }
};
