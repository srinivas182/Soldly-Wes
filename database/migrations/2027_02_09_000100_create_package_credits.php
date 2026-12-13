<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Packages bought for a named property (Sprint 30.3). A seller, or an agent upfront, buys one of
 * Soldly's packages for an address; the credit is used to list that property, or the seller gives
 * it to any agent. Soldly's packages include SRE FlexSale, recorded for the SRE statement (32.1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_packages', function (Blueprint $table) {
            $table->boolean('includes_sre')->default(false);
        });

        Schema::create('package_credits', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('seller_package_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            // An agent buying upfront buys for their agency; a seller's credit has none.
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->string('street_address', 160);
            $table->foreignId('suburb_id')->nullable()->constrained()->nullOnDelete();
            $table->string('suburb_name', 80);
            $table->string('state', 3);
            $table->string('postcode', 4);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('price_cents');
            $table->boolean('includes_sre')->default(false);
            // pending (not paid yet), available, offered (to an agent), used, refunded, expired.
            $table->string('status', 12)->default('pending')->index();
            $table->foreignId('offered_profile_id')->nullable()->constrained('agent_profiles')->nullOnDelete();
            $table->foreignId('offered_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('offered_agency_id')->nullable()->constrained('agencies')->nullOnDelete();
            $table->timestamp('offered_at')->nullable();
            $table->timestamp('offer_expires_at')->nullable();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['buyer_id', 'status']);
            $table->index(['offered_user_id', 'status']);
        });

        // Soldly's three packages (owner decision, 13 December 2026): Essentials about $850, Plus about
        // $1,450 and Premium about $1,995. Prices still at the old defaults move to the new ones; a price
        // HQ already changed is kept. Premium is added if missing. Only on a site already set up.
        if (DB::table('seller_packages')->whereNull('storefront_id')->exists()) {
            DB::table('seller_packages')->whereNull('storefront_id')->where('slug', 'essentials')->where('price_cents', 69500)->update(['price_cents' => 85000]);
            DB::table('seller_packages')->whereNull('storefront_id')->where('slug', 'plus')->where('price_cents', 129500)->update(['price_cents' => 145000]);
            if (! DB::table('seller_packages')->where('slug', 'premium')->exists()) {
                DB::table('seller_packages')->insert([
                    'slug' => 'premium',
                    'name' => 'Premium',
                    'summary' => 'The full campaign, with the most reach.',
                    'price_cents' => 199500,
                    'billing_note' => 'Until sold',
                    'features' => json_encode(['Everything in Plus', 'Premium placement on the portals', 'Video and floor plan', 'Social media campaign']),
                    'highlighted' => false,
                    'sort_order' => 35,
                    'active' => true,
                    'is_addon' => false,
                    'includes_phone_line' => true,
                    'channels' => json_encode(['website', 'rea', 'domain', 'sre']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // Soldly's own paid packages include SRE FlexSale (owner decision, 13 December 2026).
        DB::table('seller_packages')->whereNull('storefront_id')->where('is_addon', false)->where('price_cents', '>', 0)
            ->whereIn('slug', ['essentials', 'plus', 'premium'])->update(['includes_sre' => true]);
        foreach (DB::table('seller_packages')->whereNull('storefront_id')->where('includes_sre', true)->get(['id', 'channels']) as $row) {
            $channels = json_decode((string) ($row->channels ?? '[]'), true) ?: ['website', 'rea', 'domain'];
            if (! in_array('sre', $channels, true)) {
                $channels[] = 'sre';
            }
            DB::table('seller_packages')->where('id', $row->id)->update(['channels' => json_encode($channels)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('package_credits');
        Schema::table('seller_packages', function (Blueprint $table) {
            $table->dropColumn('includes_sre');
        });
    }
};
