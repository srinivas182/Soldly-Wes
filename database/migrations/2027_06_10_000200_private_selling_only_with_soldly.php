<?php

use App\Domain\Marketing\AgentPricing;
use App\Domain\Shared\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Private selling is run by the platform alone (Sprint 69.4, owner 29 Dec 2026). Agencies' private-selling switch
 * goes off and their own seller packages stop selling. Nothing is deleted: orders already paid keep working.
 * The owner confirmed no live agency sells packages yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('agencies')->where('private_selling_enabled', true)->update(['private_selling_enabled' => false]);
        DB::table('seller_packages')->whereNotNull('storefront_id')->where('active', true)->update(['active' => false, 'updated_at' => now()]);
        (new AgentPricing(app(Settings::class)))->rewordPlans();
    }

    public function down(): void
    {
        // Agencies switch packages back on themselves; which were on before isn't kept.
    }
};
