<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 71.3 (Wes's minutes, 31 Dec 2026): what an extra portal costs a private seller, by postcode, asking price and
 * package, kept by HQ; the portals a seller chose; and the prices HQ confirmed at approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_prices', function (Blueprint $table): void {
            $table->id();
            $table->string('portal_key', 40)->index();
            $table->unsignedSmallInteger('postcode_from')->nullable();
            $table->unsignedSmallInteger('postcode_to')->nullable();
            $table->unsignedBigInteger('price_from')->nullable();
            $table->unsignedBigInteger('price_to')->nullable();
            $table->string('package_slug', 60)->nullable();
            $table->unsignedInteger('amount_cents'); // before GST, like every Soldly price
            $table->string('note', 200)->nullable();
            $table->timestamps();
        });
        Schema::table('listings', function (Blueprint $table): void {
            $table->json('extra_portals')->nullable();
        });
        Schema::table('listing_reviews', function (Blueprint $table): void {
            $table->json('extra_portals')->nullable(); // [{key, name, quoted_cents, cents}] at submit, confirmed by HQ
            $table->foreignId('extra_portals_order_id')->nullable()->constrained('orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('listing_reviews', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('extra_portals_order_id');
            $table->dropColumn('extra_portals');
        });
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropColumn('extra_portals');
        });
        Schema::dropIfExists('portal_prices');
    }
};
