<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 76.1 (minutes of 2 Jan 2027): drop all the photos of a home at once; AI suggests each one's room, a caption and a
 * note, and spots appliance labels. Photos wait as "unsorted" until the owner confirms where they go. Captions and notes
 * are kept encrypted, like the rest of the card.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_card_files', function (Blueprint $table): void {
            $table->text('caption')->nullable();
            $table->text('note')->nullable();
            $table->string('suggested_room', 90)->nullable(); // a room id, or "new:<kind>"
            $table->boolean('shows_label')->default(false);
            $table->string('appliance', 80)->nullable();
            $table->timestamp('sorted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('property_card_files', function (Blueprint $table): void {
            $table->dropColumn(['caption', 'note', 'suggested_room', 'shows_label', 'appliance', 'sorted_at']);
        });
    }
};
