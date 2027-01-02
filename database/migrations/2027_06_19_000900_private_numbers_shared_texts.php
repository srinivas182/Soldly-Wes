<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 73.2: the shared number for texts too. Which buyer talked to which listing on a number (so a returning buyer
 * needs no code), whether the seller also wants buyer texts on their phone, and texts in and out counted apart.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_phone_lines', function (Blueprint $table): void {
            $table->boolean('forward_texts')->default(false);
            $table->unsignedInteger('texts_in')->default(0);
            $table->unsignedInteger('texts_out')->default(0);
        });
        Schema::create('phone_line_buyers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_phone_line_id')->constrained('listing_phone_lines')->cascadeOnDelete();
            $table->string('number', 20); // the number they called or texted
            $table->string('buyer', 20);
            $table->timestamp('last_at');
            $table->unique(['listing_phone_line_id', 'buyer']);
            $table->index(['number', 'buyer', 'last_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_line_buyers');
        Schema::table('listing_phone_lines', function (Blueprint $table): void {
            $table->dropColumn(['forward_texts', 'texts_in', 'texts_out']);
        });
    }
};
