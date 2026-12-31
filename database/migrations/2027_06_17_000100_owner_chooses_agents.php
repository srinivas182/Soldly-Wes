<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 71.6 (Wes's minutes, point 8): the owner chooses which local agents get their request. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appraisal_matches', function (Blueprint $table): void {
            $table->boolean('chosen_by_owner')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('appraisal_matches', function (Blueprint $table): void {
            $table->dropColumn('chosen_by_owner');
        });
    }
};
