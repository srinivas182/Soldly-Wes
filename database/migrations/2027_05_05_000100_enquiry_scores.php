<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 47.3: each buyer's likelihood score for a listing, with the reasons, kept on the enquiry. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            $table->unsignedSmallInteger('score')->nullable();
            $table->string('score_band', 4)->nullable(); // hot, warm, cold
            $table->json('score_reasons')->nullable();
            $table->timestamp('scored_at')->nullable();
            $table->index(['listing_id', 'score']);
        });
    }

    public function down(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropIndex(['listing_id', 'score']);
            $table->dropColumn(['score', 'score_band', 'score_reasons', 'scored_at']);
        });
    }
};
