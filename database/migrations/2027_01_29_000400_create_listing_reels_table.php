<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 16.4: an automatic vertical video reel for each listing with photos. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_reels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('pending'); // pending, ready, failed
            $table->string('path')->nullable(); // the MP4 in the media store
            $table->string('poster_path')->nullable();
            $table->string('made_from', 64)->nullable(); // fingerprint of the photos, price and words it was made from
            $table->decimal('seconds', 5, 1)->nullable();
            $table->unsignedInteger('size_bytes')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('made_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_reels');
    }
};
