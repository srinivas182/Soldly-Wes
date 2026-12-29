<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 70.1: paid assisted leads. The agency that accepts pays HQ's lead fee (on its next invoice) and gets the
 * seller to itself. It can ask for the fee back if the seller can't be reached; HQ decides.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appraisal_match_agents', function (Blueprint $table): void {
            $table->unsignedInteger('fee_cents')->nullable(); // including GST, as charged
            $table->string('fee_status', 16)->nullable(); // due, charged, waived, credited
            $table->string('stripe_invoice_item')->nullable();
            $table->string('credit_status', 16)->nullable(); // requested, credited, refused
            $table->text('credit_reason')->nullable();
            $table->timestamp('credit_requested_at')->nullable();
            $table->timestamp('credit_decided_at')->nullable();
            $table->index(['fee_status']);
            $table->index(['credit_status']);
        });
    }

    public function down(): void
    {
        Schema::table('appraisal_match_agents', function (Blueprint $table): void {
            $table->dropIndex(['fee_status']);
            $table->dropIndex(['credit_status']);
            $table->dropColumn(['fee_cents', 'fee_status', 'stripe_invoice_item', 'credit_status', 'credit_reason', 'credit_requested_at', 'credit_decided_at']);
        });
    }
};
