<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 4.4: storefront pages and the branding editor. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefronts', function (Blueprint $table) {
            $table->string('hero_path')->nullable();
            $table->text('about')->nullable();
            $table->json('contact')->nullable();      // address, phone, email, hours
            $table->json('social_links')->nullable(); // facebook, instagram, linkedin, youtube
        });

        Schema::table('agent_profiles', function (Blueprint $table) {
            $table->boolean('show_on_storefront')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('storefronts', function (Blueprint $table) {
            $table->dropColumn(['hero_path', 'about', 'contact', 'social_links']);
        });
        Schema::table('agent_profiles', function (Blueprint $table) {
            $table->dropColumn(['show_on_storefront', 'position']);
        });
    }
};
