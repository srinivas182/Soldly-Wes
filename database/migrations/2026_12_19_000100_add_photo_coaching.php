<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 4.1: photo coaching (room labels, duplicate detection). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_media', function (Blueprint $table) {
            $table->string('room', 20)->nullable();             // living, kitchen, bathroom ... (PhotoCoach::ROOMS)
            $table->unsignedTinyInteger('room_confidence')->nullable(); // 0-100 from the model; null when set by a person
            $table->string('phash', 16)->nullable();           // 64-bit difference hash, hex
            $table->timestamp('coached_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('listing_media', function (Blueprint $table) {
            $table->dropColumn(['room', 'room_confidence', 'phash', 'coached_at']);
        });
    }
};
