<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 5.1: which listings suit each portal, portal checks, live status and pull feeds. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portals', function (Blueprint $table) {
            $table->json('kinds')->nullable();   // residential, rental, land, rural, commercial, business
            $table->json('states')->nullable();  // only these states (REIWA: WA); null = everywhere
            $table->boolean('default_on')->default(false);
        });

        Schema::table('agency_portal_accounts', function (Blueprint $table) {
            $table->string('feed_token', 64)->nullable()->unique();
            $table->text('settings')->nullable(); // encrypted JSON: delivery method, FTP details
        });

        Schema::table('listing_portal_states', function (Blueprint $table) {
            $table->string('ad_url')->nullable();
            $table->json('problems')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('portals', fn (Blueprint $table) => $table->dropColumn(['kinds', 'states', 'default_on']));
        Schema::table('agency_portal_accounts', function (Blueprint $table) {
            $table->dropUnique(['feed_token']);
            $table->dropColumn(['feed_token', 'settings']);
        });
        Schema::table('listing_portal_states', fn (Blueprint $table) => $table->dropColumn(['ad_url', 'problems']));
    }
};
