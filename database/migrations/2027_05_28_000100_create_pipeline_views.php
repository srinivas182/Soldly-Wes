<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 50.9: saved views of the pipeline board, for one person or (user_id empty) the whole agency. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pipeline_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // empty: the whole agency sees it
            $table->string('name', 60);
            $table->json('filters');
            $table->timestamps();
            $table->index(['agency_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pipeline_views');
    }
};
