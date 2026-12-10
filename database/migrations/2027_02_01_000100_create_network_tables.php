<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 18.1: agent networks. Independent agents join a network agency and pay their own fee. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('networks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->boolean('join_open')->default(false); // the public "Join our network" page takes applications
            $table->text('intro')->nullable();
            $table->string('agreement_title', 160)->default('Network membership agreement');
            $table->text('agreement_body')->nullable();
            $table->unsignedInteger('agreement_version')->default(1);
            $table->timestamps();
        });

        Schema::create('network_membership_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80); // member, associate, partner
            $table->string('description', 500)->nullable();
            $table->unsignedInteger('monthly_fee_cents')->default(0); // including GST
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->boolean('can_list')->default(true); // false: referrals only
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['agency_id', 'active']);
        });

        // The licensee in charge for each state, who supervises agents registered under the network.
        Schema::create('network_licensees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('state', 3);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('licence_number', 40);
            $table->timestamps();
            $table->unique(['agency_id', 'state']);
        });

        Schema::create('network_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // set when they finish joining
            $table->foreignId('membership_type_id')->constrained('network_membership_types');
            $table->string('status', 16)->default('applied'); // applied, approved, active, paused, declined, left
            $table->string('name', 120);
            $table->string('email', 190);
            $table->string('mobile', 30)->nullable();
            $table->string('state', 3);
            $table->string('licence_basis', 12); // own, registered
            $table->string('licence_kind', 40);
            $table->string('licence_number', 40);
            $table->date('licence_expires_at');
            $table->timestamp('licence_checked_at')->nullable();
            $table->foreignId('licence_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('licence_check_note', 500)->nullable();
            $table->string('employment', 12)->default('contractor'); // contractor, employee
            $table->foreignId('supervisor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('other_agency', 160)->nullable();
            $table->string('abn', 14)->nullable();
            $table->string('pi_insurer', 120)->nullable();
            $table->date('pi_expires_at')->nullable();
            $table->string('token_hash', 64)->nullable()->unique(); // the "finish joining" link
            $table->unsignedInteger('agreement_version')->nullable();
            $table->string('agreement_signed_name', 120)->nullable();
            $table->timestamp('agreement_signed_at')->nullable();
            $table->string('agreement_ip', 45)->nullable();
            $table->string('agreement_hash', 64)->nullable(); // sha256 of the agreement text signed
            $table->string('stripe_customer_id', 64)->nullable();
            $table->string('stripe_subscription_id', 64)->nullable()->unique();
            $table->string('stripe_session_id', 80)->nullable();
            $table->string('subscription_status', 24)->nullable();
            $table->string('paused_reason', 24)->nullable(); // licence, payment, network
            $table->unsignedSmallInteger('licence_reminded_days')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'status']);
            $table->index(['agency_id', 'email']);
            $table->index(['status', 'licence_expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('network_members');
        Schema::dropIfExists('network_licensees');
        Schema::dropIfExists('network_membership_types');
        Schema::dropIfExists('networks');
    }
};
