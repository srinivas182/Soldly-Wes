<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 2.2: agency subscriptions (trial, Stripe Billing, grace and pause), team invitations
 * and licence verification.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agency_plans', function (Blueprint $table) {
            $table->string('stripe_product_id')->nullable();
            $table->string('stripe_monthly_price_id')->nullable();
            $table->unsignedInteger('stripe_monthly_price_cents')->nullable();
            $table->string('stripe_yearly_price_id')->nullable();
            $table->unsignedInteger('stripe_yearly_price_cents')->nullable();
        });

        Schema::table('agencies', function (Blueprint $table) {
            $table->foreignId('licence_verified_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('agency_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('agency_plan_id')->constrained();
            $table->string('interval', 8)->default('month');
            $table->string('status', 16)->index();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->string('stripe_subscription_id')->nullable()->unique();
            $table->string('stripe_item_id')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->json('trial_reminders_sent')->nullable();
            $table->timestamps();
        });

        Schema::create('agency_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 16);
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->index(['agency_id', 'accepted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_invitations');
        Schema::dropIfExists('agency_subscriptions');
        Schema::table('agencies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('licence_verified_by');
        });
        Schema::table('agency_plans', function (Blueprint $table) {
            $table->dropColumn(['stripe_product_id', 'stripe_monthly_price_id', 'stripe_monthly_price_cents', 'stripe_yearly_price_id', 'stripe_yearly_price_cents']);
        });
    }
};
