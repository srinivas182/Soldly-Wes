<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 6.4: the AI buyer assistant, switched per listing and per conversation. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->boolean('assistant_enabled')->nullable(); // null: the default (on for private sellers, the agency's choice otherwise)
        });
        Schema::table('agencies', function (Blueprint $table) {
            $table->boolean('assistant_enabled')->default(false);
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('assistant_state', 12)->nullable(); // active, handed_over, off
            $table->string('assistant_note', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', fn (Blueprint $table) => $table->dropColumn(['assistant_state', 'assistant_note']));
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn('assistant_enabled'));
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn('assistant_enabled'));
    }
};
