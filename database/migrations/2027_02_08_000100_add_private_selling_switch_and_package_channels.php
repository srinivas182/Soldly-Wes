<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agencies choose whether to offer private-selling packages (Sprint 30.2), and every package says
 * where it is published: our website, realestate.com.au, Domain, socialrealestate.ai. Packages that
 * publish to the portals or SRE have a minimum price, set in admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->boolean('private_selling_enabled')->default(false);
        });
        Schema::table('seller_packages', function (Blueprint $table) {
            $table->json('channels')->nullable();
        });

        // Agencies already selling packages keep doing so.
        DB::table('agencies')->whereIn('id', DB::table('storefronts')
            ->join('seller_packages', 'seller_packages.storefront_id', '=', 'storefronts.id')
            ->where('seller_packages.active', true)
            ->whereNotNull('storefronts.agency_id')
            ->select('storefronts.agency_id'))
            ->update(['private_selling_enabled' => true]);

        // Existing paid packages are portal packages; free ones are website only. Add-ons have none.
        DB::table('seller_packages')->where('is_addon', false)->where('price_cents', '>', 0)->update(['channels' => json_encode(['website', 'rea', 'domain'])]);
        DB::table('seller_packages')->where('is_addon', false)->where('price_cents', 0)->update(['channels' => json_encode(['website'])]);
    }

    public function down(): void
    {
        Schema::table('seller_packages', function (Blueprint $table) {
            $table->dropColumn('channels');
        });
        Schema::table('agencies', function (Blueprint $table) {
            $table->dropColumn('private_selling_enabled');
        });
    }
};
