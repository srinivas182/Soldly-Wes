<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each agency's website bot (Sprint 39.3): on or off, its name and greeting, who gets the leads, extra answers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_bots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(true);
            $table->string('name', 40)->nullable(); // null: "Ask Soldly" (the brand from .env)
            $table->string('greeting', 300)->nullable();
            $table->foreignId('lead_user_id')->nullable()->constrained('users')->nullOnDelete(); // who gets bookings and hand-overs on the agency site
            $table->text('faq')->nullable(); // the agency's own answers, in its words
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_bots');
    }
};
