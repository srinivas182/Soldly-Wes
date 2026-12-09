<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 10.5: moving to full service with an agency, and the weekly seller report. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('full_service_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('help_task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('requested'); // requested, agreement_sent, moved, declined, cancelled
            $table->text('seller_note')->nullable();
            $table->decimal('commission_percent', 5, 2)->nullable();
            $table->unsignedInteger('marketing_cents')->nullable();
            $table->text('agency_note')->nullable();
            $table->unsignedSmallInteger('referral_bps');
            $table->foreignId('envelope_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('refund_cents')->default(0);
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('moved_at')->nullable();
            $table->string('decline_reason', 300)->nullable();
            $table->unsignedBigInteger('sold_price')->nullable();
            $table->unsignedInteger('referral_due_cents')->nullable();
            $table->timestamp('referral_invoiced_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'status']);
            $table->index(['listing_id', 'status']);
        });
        Schema::create('seller_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->date('week_starting');
            $table->json('figures');
            $table->string('suggestion', 300);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['listing_id', 'week_starting']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_reports');
        Schema::dropIfExists('full_service_moves');
    }
};
