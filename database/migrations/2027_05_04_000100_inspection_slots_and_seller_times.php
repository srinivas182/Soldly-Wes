<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 47.1: private inspection times offered as bookable slots (one buyer each), and whether the
 * seller of an agency listing may manage inspection times (agency default, per-listing choice).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->boolean('bookable')->default(false); // a private slot buyers book online; locks when booked
            $table->string('window_key', 12)->nullable()->index(); // slots made together from one window
            $table->boolean('added_by_seller')->default(false);
        });
        Schema::table('listings', function (Blueprint $table) {
            $table->boolean('seller_manages_inspections')->nullable(); // null: the agency's default
        });
        Schema::table('agencies', function (Blueprint $table) {
            $table->boolean('seller_manages_inspections')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn('seller_manages_inspections'));
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn('seller_manages_inspections'));
        Schema::table('inspections', fn (Blueprint $table) => $table->dropColumn(['bookable', 'window_key', 'added_by_seller']));
    }
};
