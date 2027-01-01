<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 72.2: "More about this room": heating, windows, ceiling, storage, own lines and notes (notes encrypted). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_card_rooms', function (Blueprint $table): void {
            $table->json('heating')->nullable();
            $table->string('window_type', 60)->nullable();
            $table->string('window_cover', 60)->nullable();
            $table->string('window_size', 60)->nullable();
            $table->boolean('window_locks')->nullable();
            $table->string('ceiling', 60)->nullable();
            $table->string('storage', 200)->nullable();
            $table->json('extras')->nullable();
            $table->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('property_card_rooms', function (Blueprint $table): void {
            $table->dropColumn(['heating', 'window_type', 'window_cover', 'window_size', 'window_locks', 'ceiling', 'storage', 'extras', 'notes']);
        });
    }
};
