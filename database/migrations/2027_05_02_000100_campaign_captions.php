<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 46.1: a caption for each platform, the tone chosen and alt text for the image. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->json('captions')->nullable(); // facebook, instagram, linkedin
            $table->string('tone', 16)->nullable();
            $table->string('alt_text', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', fn (Blueprint $table) => $table->dropColumn(['captions', 'tone', 'alt_text']));
    }
};
