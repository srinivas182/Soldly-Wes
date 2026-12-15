<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 46.2: listing videos in every shape (square and landscape next to vertical), the owner's
 * choice of photos, order, length and music, and HQ's small royalty-free music library.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_reels', function (Blueprint $table) {
            $table->json('files')->nullable(); // shape => {path, poster_path, size_bytes}
            $table->json('settings')->nullable(); // {photo_ids, length, music, qr}
        });
        Schema::create('reel_music_tracks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('artist', 80)->nullable();
            $table->string('licence', 255); // where it came from and the licence, so anyone can check
            $table->string('path');
            $table->string('mime_type', 40);
            $table->unsignedInteger('size_bytes');
            $table->boolean('active')->default(true);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reel_music_tracks');
        Schema::table('listing_reels', function (Blueprint $table) {
            $table->dropColumn(['files', 'settings']);
        });
    }
};
