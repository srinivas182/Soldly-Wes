<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 18.3: referrals, revenue share and payouts in agent networks. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('networks', function (Blueprint $table) {
            $table->json('referral_fees')->nullable(); // percent of the receiving agent's commission, by kind: buyer, seller, landlord
            $table->decimal('network_share_percent', 5, 2)->default(20); // the network's cut of each agent's commission
            $table->boolean('recruitment_enabled')->default(false);
            $table->json('recruitment_levels')->nullable(); // percent of the network's cut, level 1 first
            $table->unsignedSmallInteger('recruitment_months')->default(36);
            $table->unsignedInteger('recruitment_cap_cents')->nullable(); // per payee per financial year
            $table->string('payout_mode', 8)->default('approve'); // approve, auto
            $table->string('payout_frequency', 8)->default('monthly'); // weekly, monthly
            $table->unsignedInteger('payout_min_cents')->default(5000);
            $table->boolean('payout_add_gst')->default(true);
            $table->text('aba')->nullable(); // encrypted: the network's bank file details (user id, bank, BSB, account, name)
            $table->timestamp('legal_review_confirmed_at')->nullable();
            $table->foreignId('legal_review_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('network_members', function (Blueprint $table) {
            $table->foreignId('sponsor_member_id')->nullable()->constrained('network_members')->nullOnDelete();
            $table->string('referral_code', 12)->nullable()->unique();
            $table->boolean('gst_registered')->default(false);
            $table->string('payout_account_id', 64)->nullable(); // Stripe Express account for payouts
            $table->boolean('payout_account_ready')->default(false);
            $table->text('bank_details')->nullable(); // encrypted: BSB, account number and name, for ABA files
        });

        Schema::create('network_referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // buyer, seller, landlord
            $table->foreignId('referrer_member_id')->nullable()->constrained('network_members')->nullOnDelete();
            $table->string('referrer_name', 120)->nullable(); // someone outside the network
            $table->string('referrer_email', 190)->nullable();
            $table->foreignId('receiver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained('pipeline_deals')->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete(); // a buyer's purchase, once known
            $table->string('client_name', 120);
            $table->string('client_email', 190)->nullable();
            $table->string('client_phone', 30)->nullable();
            $table->string('address', 200)->nullable();
            $table->text('notes')->nullable();
            $table->decimal('fee_percent', 5, 2)->default(0); // fixed when it's made
            $table->string('status', 12)->default('offered'); // offered, accepted, declined, converted, lost
            $table->timestamp('respond_by')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->string('decline_note', 300)->nullable();
            $table->json('declined_by')->nullable(); // receivers who passed, so it isn't offered to them again
            $table->timestamps();
            $table->index(['agency_id', 'status']);
            $table->index(['receiver_user_id', 'status']);
        });

        Schema::create('network_payout_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('draft'); // draft, approved, funded, paid, cancelled
            $table->string('method', 8)->default('stripe'); // stripe, aba
            $table->unsignedInteger('total_cents')->default(0);
            $table->unsignedInteger('count')->default(0);
            $table->string('stripe_session_id', 80)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('funded_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('error', 400)->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'status']);
        });

        Schema::create('network_earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12); // referral, recruitment
            $table->unsignedTinyInteger('level')->default(0);
            $table->foreignId('member_id')->nullable()->constrained('network_members')->nullOnDelete(); // the payee, if in the network
            $table->string('payee_name', 120);
            $table->string('payee_email', 190)->nullable();
            $table->foreignId('deal_id')->nullable()->constrained('pipeline_deals')->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('referral_id')->nullable()->constrained('network_referrals')->nullOnDelete();
            $table->foreignId('source_member_id')->nullable()->constrained('network_members')->nullOnDelete(); // whose sale it came from
            $table->unsignedInteger('base_cents');
            $table->decimal('percent', 5, 2);
            $table->unsignedInteger('amount_cents');
            $table->unsignedInteger('gst_cents')->default(0);
            $table->string('status', 10)->default('pending'); // pending, approved, paid, cancelled
            $table->foreignId('payout_run_id')->nullable()->constrained('network_payout_runs')->nullOnDelete();
            $table->string('transfer_id', 64)->nullable();
            $table->timestamp('earned_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['deal_id', 'kind', 'level', 'payee_email', 'member_id']);
            $table->index(['agency_id', 'status']);
            $table->index(['member_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('network_earnings');
        Schema::dropIfExists('network_payout_runs');
        Schema::dropIfExists('network_referrals');
        Schema::table('network_members', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sponsor_member_id');
            $table->dropColumn(['referral_code', 'gst_registered', 'payout_account_id', 'payout_account_ready', 'bank_details']);
        });
        Schema::table('networks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('legal_review_by');
            $table->dropColumn(['referral_fees', 'network_share_percent', 'recruitment_enabled', 'recruitment_levels', 'recruitment_months', 'recruitment_cap_cents',
                'payout_mode', 'payout_frequency', 'payout_min_cents', 'payout_add_gst', 'aba', 'legal_review_confirmed_at']);
        });
    }
};
