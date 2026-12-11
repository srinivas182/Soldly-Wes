<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 2.3: agency packages and add-ons, Stripe Connect accounts for agency storefronts,
 * and promo codes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_packages', function (Blueprint $table) {
            $table->boolean('is_addon')->default(false)->after('price_cents');
        });

        Schema::create('storefront_payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('storefront_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('stripe_account_id')->unique();
            $table->string('status', 16)->default('pending');
            $table->boolean('charges_enabled')->default(false);
            $table->boolean('payouts_enabled')->default(false);
            $table->boolean('details_submitted')->default(false);
            $table->json('requirements')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();
        });

        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            // Empty means SoldSolo's own storefront.
            $table->foreignId('storefront_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('description', 120)->nullable();
            $table->string('kind', 8); // percent | amount
            $table->unsignedInteger('amount'); // basis points for percent, cents for amount
            $table->json('package_slugs')->nullable(); // empty means every package
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['storefront_id', 'code']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('promo_code_id')->nullable()->after('listing_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promo_code_id');
        });
        Schema::dropIfExists('promo_codes');
        Schema::dropIfExists('storefront_payment_accounts');
        Schema::table('seller_packages', function (Blueprint $table) {
            $table->dropColumn('is_addon');
        });
    }
};
