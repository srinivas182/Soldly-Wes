<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 72.5: get help by link. A photographer, a trade or family adds to chosen rooms without an account, for 1, 7
 * or 30 days. What they add is marked with their link until the owner keeps or removes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_card_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('property_card_id')->constrained('property_cards')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->text('token'); // encrypted, so the owner can copy the link again
            $table->string('name', 60);
            $table->string('role', 20);
            $table->json('room_ids');
            $table->timestamp('expires_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamps();
        });
        Schema::table('property_card_files', function (Blueprint $table): void {
            $table->foreignId('added_by_link_id')->nullable()->constrained('property_card_links')->nullOnDelete();
        });
        Schema::table('property_card_things', function (Blueprint $table): void {
            $table->foreignId('added_by_link_id')->nullable()->constrained('property_card_links')->nullOnDelete();
        });
        Schema::table('property_card_rooms', function (Blueprint $table): void {
            $table->json('helper_fields')->nullable(); // field => link id, until the owner keeps or removes it
        });
    }

    public function down(): void
    {
        Schema::table('property_card_rooms', fn (Blueprint $t) => $t->dropColumn('helper_fields'));
        Schema::table('property_card_things', fn (Blueprint $t) => $t->dropConstrainedForeignId('added_by_link_id'));
        Schema::table('property_card_files', fn (Blueprint $t) => $t->dropConstrainedForeignId('added_by_link_id'));
        Schema::dropIfExists('property_card_links');
    }
};
