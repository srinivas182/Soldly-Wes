<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 15C.4: an agency package can add a fee when the home sells: a fixed amount, or a percentage
 * of the sale price with an optional cap. Amounts include GST, like the package price.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_packages', function (Blueprint $table) {
            $table->string('success_fee_kind', 10)->nullable(); // fixed or percent
            $table->unsignedInteger('success_fee_cents')->nullable();
            $table->decimal('success_fee_percent', 5, 2)->nullable();
            $table->unsignedInteger('success_fee_cap_cents')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('seller_packages', fn (Blueprint $table) => $table->dropColumn(['success_fee_kind', 'success_fee_cents', 'success_fee_percent', 'success_fee_cap_cents']));
    }
};
