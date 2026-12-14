<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The monthly partner revenue statement (Sprint 35.8). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_statements', function (Blueprint $table): void {
            $table->id();
            $table->string('period', 7)->unique(); // YYYY-MM, Sydney time
            $table->json('data');
            $table->timestamp('generated_at');
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_statements');
    }
};
