<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each AI draft, rewrite or review of a website page (Sprint 30.6), counted against the monthly allowance. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_ai_uses', function (Blueprint $table) {
            $table->id();
            $table->string('site', 40)->index();
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10); // draft, rewrite, review
            $table->string('model', 120);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['agency_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_ai_uses');
    }
};
