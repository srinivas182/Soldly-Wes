<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 2.1: orders, payments through Stripe, GST tax invoices and credit notes, refunds and
 * received Stripe webhooks. Amounts are in cents, GST inclusive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->boolean('gst_registered')->default(false)->after('abn');
            $table->timestamp('abn_verified_at')->nullable();
            $table->timestamp('licence_verified_at')->nullable();
            $table->string('stripe_customer_id', 64)->nullable()->unique();
        });

        Schema::create('stripe_events', function (Blueprint $table) {
            $table->id();
            $table->string('stripe_id', 80)->unique();
            $table->string('type', 80)->index();
            /** Connected account the event came from (agency payments), if any. */
            $table->string('account', 64)->nullable();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('kind', 20);
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('storefront_id')->nullable()->constrained()->nullOnDelete();
            /** The agency that sells (and invoices). Empty means SoldSolo. */
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->string('buyer_name', 190);
            $table->string('buyer_email', 190);
            $table->string('buyer_abn', 20)->nullable();
            $table->unsignedInteger('subtotal_cents');
            $table->unsignedInteger('discount_cents')->default(0);
            $table->unsignedInteger('total_cents');
            $table->unsignedInteger('gst_cents');
            $table->unsignedInteger('refunded_cents')->default(0);
            $table->string('stripe_account', 64)->nullable();
            $table->string('stripe_checkout_session_id', 120)->nullable()->unique();
            $table->string('stripe_payment_intent_id', 120)->nullable()->index();
            $table->string('stripe_invoice_id', 120)->nullable()->unique();
            $table->string('payment_method', 40)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['agency_id', 'status']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seller_package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description', 200);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedInteger('total_cents');
            $table->boolean('is_addon')->default(false);
            $table->timestamps();
        });

        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->string('issuer_key', 40)->primary();
            $table->unsignedInteger('next_number')->default(1);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('issuer_key', 40);
            $table->string('number', 30);
            /** tax_invoice, invoice (issuer not registered for GST) or credit_note */
            $table->string('type', 20);
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('refund_id')->nullable();
            $table->foreignId('original_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('issuer_name', 190);
            $table->string('issuer_abn', 20)->nullable();
            $table->boolean('issuer_gst_registered');
            $table->string('issuer_email', 190)->nullable();
            $table->string('buyer_name', 190);
            $table->string('buyer_email', 190);
            $table->string('buyer_abn', 20)->nullable();
            $table->json('lines');
            $table->unsignedInteger('total_cents');
            $table->unsignedInteger('gst_cents');
            $table->string('reason', 255)->nullable();
            $table->timestamp('issued_at');
            $table->timestamps();

            $table->unique(['issuer_key', 'number']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->string('reason', 255);
            $table->string('status', 20)->default('pending');
            $table->string('stripe_refund_id', 120)->nullable()->unique();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_sequences');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('stripe_events');
        Schema::table('agencies', function (Blueprint $table) {
            $table->dropUnique(['stripe_customer_id']);
            $table->dropColumn(['gst_registered', 'abn_verified_at', 'licence_verified_at', 'stripe_customer_id']);
        });
    }
};
