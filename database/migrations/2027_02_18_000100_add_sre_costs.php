<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 31.4: the SRE part of a Soldly package shows as its own invoice line (what Soldly pays SRE),
 * and the website price moves off the SRE-feed price at the next billing date when the feed stops.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('kind', 10)->nullable(); // 'sre': the SRE part of a Soldly package
        });
        Schema::table('agencies', function (Blueprint $table) {
            $table->timestamp('sre_feed_off_at')->nullable(); // the SRE feed stops (and its price) at the next billing date
        });
    }

    public function down(): void
    {
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn('sre_feed_off_at'));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('kind'));
    }
};
