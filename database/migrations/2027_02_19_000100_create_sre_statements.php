<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 32.1: the monthly statement of what Soldly owes socialrealestate.ai, reconciled against
 * SRE's own figures, and locked when the month is closed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sre_statements', function (Blueprint $table) {
            $table->id();
            $table->string('period', 7)->unique(); // YYYY-MM, Australian time
            $table->string('status', 10)->default('open'); // open, closed
            $table->json('notes')->nullable(); // reference => why it differs
            $table->json('snapshot')->nullable(); // lines, reconciliation and totals when closed
            $table->integer('owed_cents')->default(0);
            $table->integer('referral_cents')->default(0);
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sre_partner_figures', function (Blueprint $table) {
            $table->id();
            $table->string('period', 7)->index();
            $table->string('reference', 64); // Soldly's order reference
            $table->integer('amount_cents');
            $table->string('source', 10); // api, csv
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sre_partner_figures');
        Schema::dropIfExists('sre_statements');
    }
};
