<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 49.4: an agency moving to another cell is paused for changes, then marked as moved. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table): void {
            $table->string('cell_move_status', 10)->nullable(); // moving, moved
            $table->string('cell_moved_to', 8)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn(['cell_move_status', 'cell_moved_to']));
    }
};
