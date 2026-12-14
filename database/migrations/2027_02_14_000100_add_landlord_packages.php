<?php

use App\Domain\Marketing\LandlordPackages;
use App\Support\Brand;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 30.8: packages for private landlords ("Rent out privately"). A package is for selling
 * (the default) or for renting out; landlord packages are added where Soldly's packages exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_packages', function (Blueprint $table) {
            $table->string('audience', 10)->default('sale')->after('is_addon');
        });

        if (! DB::table('seller_packages')->whereNull('storefront_id')->exists()) {
            return; // a fresh database: the seeder adds them
        }
        foreach (Brand::deep(LandlordPackages::DEFAULTS) as $p) {
            if (DB::table('seller_packages')->where('slug', $p['slug'])->exists()) {
                continue;
            }
            DB::table('seller_packages')->insert([
                ...$p,
                'features' => json_encode($p['features']),
                'channels' => json_encode($p['channels']),
                'audience' => LandlordPackages::AUDIENCE,
                'active' => true,
                'is_addon' => false,
                'includes_phone_line' => false,
                'includes_sre' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('seller_packages')->where('audience', LandlordPackages::AUDIENCE)->whereNull('storefront_id')
            ->whereNotExists(fn ($q) => $q->from('package_credits')->whereColumn('package_credits.seller_package_id', 'seller_packages.id'))
            ->delete();
        Schema::table('seller_packages', function (Blueprint $table) {
            $table->dropColumn('audience');
        });
    }
};
