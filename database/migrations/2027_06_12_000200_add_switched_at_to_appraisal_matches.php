<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 70.2: a seller can switch agent once, free. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appraisal_matches', function (Blueprint $table): void {
            $table->timestamp('switched_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('appraisal_matches', function (Blueprint $table): void {
            $table->dropColumn('switched_at');
        });
    }
};
