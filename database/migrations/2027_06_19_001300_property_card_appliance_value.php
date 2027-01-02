<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 76.2 (minutes of 2 Jan 2027): AI estimates what an appliance is worth today, from its photo, condition and the
 * year it was bought. Kept as a range with the reasons, encrypted like the price paid, and always called an estimate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_card_things', function (Blueprint $table): void {
            $table->string('condition', 20)->nullable();
            $table->text('value_low')->nullable();
            $table->text('value_high')->nullable();
            $table->text('value_reason')->nullable();
            $table->timestamp('valued_at')->nullable();
            $table->string('photo_file_id', 26)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('property_card_things', function (Blueprint $table): void {
            $table->dropColumn(['condition', 'value_low', 'value_high', 'value_reason', 'valued_at', 'photo_file_id']);
        });
    }
};
