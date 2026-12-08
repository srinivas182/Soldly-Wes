<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 3.3: AI writing log, photo feature suggestions, and which text the AI wrote. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_ai_generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 24); // photo_features | write
            $table->string('model', 120);
            $table->json('input');      // facts and options sent (never contact details or photos)
            $table->json('output');
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->timestamps();

            $table->index(['listing_id', 'kind']);
        });

        Schema::create('listing_photo_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 60)->nullable(); // a feature slug from the checklist
            $table->string('label', 60);
            $table->boolean('confirmed')->nullable(); // empty until the seller answers
            $table->timestamps();

            $table->unique(['listing_id', 'label']);
        });

        Schema::table('listings', function (Blueprint $table) {
            $table->json('highlights')->nullable();  // confirmed details seen in photos, e.g. "stone benchtops"
            $table->json('ai_assisted')->nullable(); // field => fingerprint of the AI text used
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn(['highlights', 'ai_assisted']);
        });
        Schema::dropIfExists('listing_photo_suggestions');
        Schema::dropIfExists('listing_ai_generations');
    }
};
