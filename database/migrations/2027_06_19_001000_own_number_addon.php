<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 73.3 (Wes, 2 Jan 2027): private listings use the shared number with a code; a number of the listing's own is
 * a paid add-on. HQ's own add-on (no storefront); HQ sets its price in Plans and pricing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('seller_packages')->whereNull('storefront_id')->where('slug', 'own-number')->doesntExist()) {
            DB::table('seller_packages')->insert([
                'storefront_id' => null,
                'slug' => 'own-number',
                'name' => 'Your own phone number',
                'summary' => 'A mobile number just for your listing, so buyers call and text without a code.',
                'price_cents' => 2900,
                'is_addon' => true,
                'billing_note' => 'Until your home is sold',
                'features' => json_encode(['A mobile number just for your listing', 'No code for buyers to key in', 'Calls and texts from the same number']),
                'highlighted' => false,
                'sort_order' => 165,
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('seller_packages')->whereNull('storefront_id')->where('slug', 'own-number')->delete();
    }
};
