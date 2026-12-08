<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 3.1: fields the one listing form needs for land, commercial and business listings. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            // exact | range | offers_over | hidden: how the price is shown to buyers.
            $table->string('price_mode', 16)->nullable();
            $table->string('zoning', 60)->nullable();
            $table->json('lease_details')->nullable();
            $table->json('business_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn(['price_mode', 'zoning', 'lease_details', 'business_details']);
        });
    }
};
