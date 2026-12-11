<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1.2: storefronts. Each agency has one; SoldSolo's own private-sale service is the
 * "house" storefront with no agency. Requests are routed to a storefront by host name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefronts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_house')->default(false)->index();
            $table->string('name', 120);
            $table->string('slug', 63)->unique();
            /** Own domain (lower case, no scheme). Otherwise <slug>.<storefront base domain>. */
            $table->string('domain', 190)->nullable()->unique();
            $table->string('tagline', 200)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('primary_color', 7)->default('#1F5C4A');
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
        });

        Schema::table('seller_packages', function (Blueprint $table) {
            // Empty means SoldSolo's own packages (house storefront). Agency packages arrive in Sprint 2.
            $table->foreignId('storefront_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->dropUnique(['slug']);
            $table->unique(['storefront_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::table('seller_packages', function (Blueprint $table) {
            $table->dropUnique(['storefront_id', 'slug']);
            $table->dropConstrainedForeignId('storefront_id');
            $table->unique('slug');
        });

        Schema::dropIfExists('storefronts');
    }
};
