<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 48.28 (Parul's round 3).
 *  - storefronts.team_saved_at: when the agency last chose its own "Our team". Until then, an agent whose
 *    page is published appears on the storefront's team, so buyers can find agents from the storefront.
 *  - Agents with a published page already show (nobody had chosen a team: the switch defaulted to off).
 *  - CRM connections saved as "live" (never a status the sync recognised) become "active".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefronts', function (Blueprint $table) {
            $table->timestamp('team_saved_at')->nullable();
        });

        DB::table('agent_profiles')
            ->where('show_on_storefront', false)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('agent_sites')
                ->whereColumn('agent_sites.agency_id', 'agent_profiles.agency_id')
                ->whereColumn('agent_sites.user_id', 'agent_profiles.user_id')
                ->where('agent_sites.published', true))
            ->update(['show_on_storefront' => true]);

        DB::table('crm_connections')->where('status', 'live')->update(['status' => 'active']);
    }

    public function down(): void
    {
        Schema::table('storefronts', function (Blueprint $table) {
            $table->dropColumn('team_saved_at');
        });
    }
};
