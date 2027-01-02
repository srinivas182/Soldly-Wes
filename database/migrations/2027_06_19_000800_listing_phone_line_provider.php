<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 73.1: which provider a line's number is with (Twilio or Plivo); lines already set up are Twilio's. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_phone_lines', function (Blueprint $table): void {
            $table->string('provider', 20)->default('twilio');
        });
    }

    public function down(): void
    {
        Schema::table('listing_phone_lines', function (Blueprint $table): void {
            $table->dropColumn('provider');
        });
    }
};
