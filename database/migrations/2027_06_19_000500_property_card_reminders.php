<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 72.7: when the owner was last asked "Is your Property Card still right?", and told a warranty ends soon. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_cards', fn (Blueprint $t) => $t->timestamp('check_told_at')->nullable());
        Schema::table('property_card_things', fn (Blueprint $t) => $t->timestamp('warranty_told_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('property_cards', fn (Blueprint $t) => $t->dropColumn('check_told_at'));
        Schema::table('property_card_things', fn (Blueprint $t) => $t->dropColumn('warranty_told_at'));
    }
};
