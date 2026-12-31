<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 71.11 (Srini, 31 Dec 2026): when a private number's month runs out, the seller buys more minutes and texts.
 * The add-on is HQ's (no storefront); HQ changes its price and amounts in Plans and pricing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_phone_lines', function (Blueprint $table): void {
            $table->timestamp('limit_told_at')->nullable(); // the seller was told this month's minutes or texts ran out
        });
        if (DB::table('seller_packages')->whereNull('storefront_id')->where('slug', 'number-top-up')->doesntExist()) {
            DB::table('seller_packages')->insert([
                'storefront_id' => null,
                'slug' => 'number-top-up',
                'name' => 'More calls and texts',
                'summary' => '30 more call minutes and 50 more texts on your private number, for the rest of this month.',
                'price_cents' => 1500,
                'is_addon' => true,
                'billing_note' => 'This month',
                'features' => json_encode(['30 more call minutes', '50 more texts', 'For your private number, this month']),
                'highlighted' => false,
                'sort_order' => 160,
                'active' => true,
                'line_minutes_month' => 30,
                'line_texts_month' => 50,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('seller_packages')->whereNull('storefront_id')->where('slug', 'number-top-up')->delete();
        Schema::table('listing_phone_lines', function (Blueprint $table): void {
            $table->dropColumn('limit_told_at');
        });
    }
};
