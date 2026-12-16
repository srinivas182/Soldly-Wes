<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 15C.2: each package says who does the work. Agencies' existing packages start as
 * "Agent-assisted" with no jobs ticked, so nothing changes for sellers until the agency edits them;
 * Soldly's own packages are "You sell it".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_packages', function (Blueprint $table) {
            $table->string('service_level', 12)->default('assisted');
            $table->json('agent_jobs')->nullable();
        });
        DB::table('seller_packages')->whereNull('storefront_id')->update(['service_level' => 'diy']);
    }

    public function down(): void
    {
        Schema::table('seller_packages', fn (Blueprint $table) => $table->dropColumn(['service_level', 'agent_jobs']));
    }
};
