<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 70.7 (retest 30 Dec 2026): remember whether someone signed up to sell or to buy, so a new seller who has not
 * listed yet lands on My sale, not the buyer area.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('signed_up_as', 12)->nullable()->after('storefront_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('signed_up_as');
        });
    }
};
