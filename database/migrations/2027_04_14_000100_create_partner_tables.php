<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Referral partners (Sprint 40): every agency and agent, and anyone else who joins. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 10); // agency, agent, partner
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete(); // the agency it is, or the agent's agency
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // the agent or outside partner
            $table->string('code', 16)->unique();
            $table->string('status', 10)->default('active'); // active, paused
            $table->decimal('rate_percent', 5, 2)->nullable(); // HQ's override for this partner
            $table->string('abn', 20)->nullable();
            $table->string('payout_account_id', 60)->nullable(); // Stripe Express
            $table->boolean('payout_account_ready')->default(false);
            $table->text('bank_details')->nullable(); // encrypted bsb, account, name
            $table->timestamps();
            $table->unique(['kind', 'agency_id', 'user_id']);
        });

        Schema::create('partner_clicks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->string('visitor', 64);
            $table->string('landing', 200)->nullable();
            $table->date('day');
            $table->timestamp('created_at')->nullable();
            $table->unique(['partner_id', 'visitor', 'day']);
        });

        Schema::create('partner_referrals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->unique()->constrained()->nullOnDelete(); // one referrer per agency
            $table->string('lead_name', 120)->nullable();
            $table->string('lead_email', 190)->nullable();
            $table->string('source', 16); // demo, chat, enquiry, trial
            $table->decimal('rate_percent', 5, 2); // locked when the referral starts
            $table->unsignedSmallInteger('term_months')->nullable(); // null: for the life of the subscription
            $table->timestamp('lead_at')->nullable();
            $table->timestamp('trial_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['partner_id', 'created_at']);
            $table->index('lead_email');
        });

        Schema::create('partner_payouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->string('period', 10);
            $table->unsignedInteger('amount_cents');
            $table->string('method', 8); // stripe, bank
            $table->string('status', 10); // ready, approved, paid, failed, cancelled
            $table->string('statement_number', 24)->nullable()->unique();
            $table->string('transfer_id', 60)->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('partner_commissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('partner_referral_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stripe_invoice_id', 80);
            $table->string('kind', 10)->default('earned'); // earned, reversal
            $table->unsignedInteger('base_cents'); // what the agency paid, before GST
            $table->decimal('rate_percent', 5, 2);
            $table->integer('amount_cents'); // negative for a reversal
            $table->string('status', 10); // pending, available, paid, reversed
            $table->timestamp('available_at');
            $table->foreignId('partner_payout_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['partner_referral_id', 'stripe_invoice_id', 'kind']);
            $table->index(['partner_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_commissions');
        Schema::dropIfExists('partner_payouts');
        Schema::dropIfExists('partner_referrals');
        Schema::dropIfExists('partner_clicks');
        Schema::dropIfExists('partners');
    }
};
