<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each agent's own plan, and who pays for it (Sprint 51.5, owner 21 Dec 2026: "agency chooses who pays").
 * No plan means the agency's plan; the agency pays unless it chose the agent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agency_user', function (Blueprint $table): void {
            $table->foreignId('agent_plan_id')->nullable()->after('role')->constrained('agency_plans')->nullOnDelete();
            $table->string('paid_by', 10)->default('agency')->after('agent_plan_id');
        });

        // An agent who pays for their own plan has their own Stripe subscription.
        Schema::create('agent_seat_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_plan_id')->constrained('agency_plans');
            $table->string('interval', 10)->default('month');
            $table->string('status', 20)->default('unpaid'); // unpaid, active, past_due, cancelled
            $table->string('stripe_customer_id')->nullable();
            $table->string('stripe_subscription_id')->nullable()->unique();
            $table->timestamp('current_period_ends_at')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_seat_subscriptions');
        Schema::table('agency_user', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('agent_plan_id');
            $table->dropColumn('paid_by');
        });
    }
};
