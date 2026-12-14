<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** AI simulator role-plays (Sprint 41.3): one row per practice session, 1 AI credit each. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academy_sim_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('scenario', 30);
            $table->string('difficulty', 20);
            $table->json('persona'); // who the AI plays and the anonymised example (no names, addresses or contacts)
            $table->json('turns'); // [{who: agent|ai, text}]
            $table->string('status', 20)->default('active'); // active, finished, failed
            $table->unsignedTinyInteger('score')->nullable();
            $table->json('feedback')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academy_sim_sessions');
    }
};
