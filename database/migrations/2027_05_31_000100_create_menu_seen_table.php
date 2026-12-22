<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 53.4: when someone last opened a menu page, so its count shows only what is new since then. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_seen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->timestamp('seen_at');
            $table->unique(['user_id', 'agency_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_seen');
    }
};
