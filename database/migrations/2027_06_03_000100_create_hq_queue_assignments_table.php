<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 59.2: who at HQ is looking after a work-queue item. The items themselves live on their own records. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_queue_assignments', function (Blueprint $table) {
            $table->string('item_key', 80)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_queue_assignments');
    }
};
