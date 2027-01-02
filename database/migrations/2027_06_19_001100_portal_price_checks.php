<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 75.3 (minutes of 2 Jan 2027): HQ uploads portal prices as CSV or Excel and checks them with AI. Each price
 * remembers when it was last checked; each portal can have the link to its public price page; the AI's suggestions
 * wait for HQ to accept or ignore them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_prices', function (Blueprint $table): void {
            $table->timestamp('checked_at')->nullable();
        });
        Schema::table('portals', function (Blueprint $table): void {
            $table->string('price_page_url', 500)->nullable();
            $table->timestamp('prices_checked_at')->nullable();
        });
        Schema::create('portal_price_suggestions', function (Blueprint $table): void {
            $table->id();
            $table->string('portal_key', 40)->index();
            $table->foreignId('portal_price_id')->nullable()->constrained('portal_prices')->nullOnDelete();
            $table->unsignedInteger('current_cents')->nullable();
            $table->unsignedInteger('suggested_cents'); // before GST, like every Soldly price
            $table->string('covers', 200)->nullable(); // what the page says the price is for, in its words
            $table->string('quote', 400); // the page's own words, checked to be on the page
            $table->string('source_url', 500);
            $table->string('status', 12)->default('pending'); // pending, accepted, ignored
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_price_suggestions');
        Schema::table('portals', function (Blueprint $table): void {
            $table->dropColumn(['price_page_url', 'prices_checked_at']);
        });
        Schema::table('portal_prices', function (Blueprint $table): void {
            $table->dropColumn('checked_at');
        });
    }
};
