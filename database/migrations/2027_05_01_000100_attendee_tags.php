<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 45.3: short tags on each attendee (price, backyard, finance…), from the agent's voice note or chosen by hand. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspection_attendances', function (Blueprint $table): void {
            $table->json('tags')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inspection_attendances', fn (Blueprint $table) => $table->dropColumn('tags'));
    }
};
