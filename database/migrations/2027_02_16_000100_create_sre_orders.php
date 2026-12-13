<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 31.2: SRE packages ordered from a listing (SRE invoices the agent directly; Soldly keeps a
 * copy for information), and each agency's default SRE package.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sre_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('package_id', 64);
            $table->string('name', 120);
            $table->unsignedInteger('price_cents')->default(0);
            $table->string('status', 16)->default('ordered'); // ordered, active, cancelled, failed
            $table->string('external_id', 64)->nullable();
            $table->timestamps();
            $table->index(['listing_id', 'status']);
        });

        Schema::table('agencies', function (Blueprint $table) {
            $table->string('sre_default_package', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn('sre_default_package'));
        Schema::dropIfExists('sre_orders');
    }
};
