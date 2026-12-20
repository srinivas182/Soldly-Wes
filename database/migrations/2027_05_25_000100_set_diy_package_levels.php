<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 48.23: the 15C.2 migration marked Soldly's own packages "You sell it" only for the rows that
 * existed then; the seeder recreated them (demo reset, new installs) with the column default
 * "Agent-assisted", and every new agency copied that. Free, Essentials, Plus and the landlord packages
 * are sell-it-yourself: fix them, and agency copies nobody has edited (no jobs chosen yet).
 */
return new class extends Migration
{
    public const SLUGS = ['free', 'essentials', 'plus', 'landlord-essentials', 'landlord-plus'];

    public function up(): void
    {
        DB::table('seller_packages')->whereIn('slug', self::SLUGS)->where('service_level', 'assisted')->whereNull('agent_jobs')
            ->update(['service_level' => 'diy']);
    }

    public function down(): void
    {
        // Nothing to undo: "You sell it" is what these packages always meant.
    }
};
