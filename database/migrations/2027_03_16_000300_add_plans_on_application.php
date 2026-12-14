<?php

use App\Domain\Marketing\AgentPlanDrafts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plans priced on application (Sprint 35.7), and the vision's agent plans as drafts: Essentials,
 * Growth and Bespoke start switched off so HQ checks them in Admin → Pricing before they show.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agency_plans', function (Blueprint $table): void {
            $table->boolean('price_on_application')->default(false); // shows "Book a call", never bought online
        });
        // Only on a platform that already has plans; a fresh install gets its plans from the seeder.
        if (DB::table('agency_plans')->exists()) {
            app(AgentPlanDrafts::class)->add();
        }
    }

    public function down(): void
    {
        DB::table('agency_plans')->whereIn('slug', ['essentials', 'growth', 'bespoke'])->where('active', false)->delete();
        Schema::table('agency_plans', function (Blueprint $table): void {
            $table->dropColumn('price_on_application');
        });
    }
};
