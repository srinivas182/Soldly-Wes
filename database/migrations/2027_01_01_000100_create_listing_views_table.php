<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily views of each listing's page on SoldSolo (people, not bots; once per visitor per day), so the
 * seller and agency dashboards can show the week's views beside the portals' own numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('views')->default(0);
            $table->unique(['listing_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_views');
    }
};
