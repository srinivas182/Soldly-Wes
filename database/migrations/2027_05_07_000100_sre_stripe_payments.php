<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 48.1–48.2: one saved card for Soldly and socialrealestate.ai. People get a Stripe customer
 * (cards are held by Stripe), orders record the SRE part sent to SRE with the charge, and every SRE
 * payment is kept for HQ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('stripe_customer_id', 64)->nullable()->unique();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('sre_transfer_cents')->default(0); // the SRE part paid to SRE with the charge
        });
        Schema::create('sre_payments', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16); // package_part (in a seller's package) or package (an SRE package)
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sre_order_id')->nullable()->constrained('sre_orders')->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payer', 8); // agency or user
            $table->unsignedInteger('amount_cents');
            $table->string('status', 16); // pending, needs_action, paid, failed, cancelled, refunded
            $table->string('stripe_payment_intent_id', 64)->nullable()->index();
            $table->string('stripe_checkout_session_id', 80)->nullable();
            $table->string('pay_token', 40)->nullable()->unique();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 255)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
        });
        Schema::table('agencies', function (Blueprint $table) {
            $table->string('sre_billing', 8)->default('agency'); // whose card pays SRE packages: agency or agent
        });
    }

    public function down(): void
    {
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn('sre_billing'));
        Schema::dropIfExists('sre_payments');
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('sre_transfer_cents'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['stripe_customer_id']);
            $table->dropColumn('stripe_customer_id');
        });
    }
};
