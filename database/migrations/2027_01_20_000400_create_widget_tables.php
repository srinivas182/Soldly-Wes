<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 13.4: the website widget and the WordPress plugin. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('widget_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40)->unique(); // publishable: pk_live_…
            $table->json('domains'); // the only sites it works on (example.com.au or *.example.com.au)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::table('storefronts', function (Blueprint $table) {
            // Which site is each listing's main address (Sprint 13 decision 7).
            $table->string('main_site', 10)->default('storefront'); // storefront, website
            $table->string('website_listing_url', 300)->nullable(); // e.g. https://harbour.com.au/listings/{id}
        });
    }

    public function down(): void
    {
        Schema::table('storefronts', fn (Blueprint $t) => $t->dropColumn(['main_site', 'website_listing_url']));
        Schema::dropIfExists('widget_keys');
    }
};
