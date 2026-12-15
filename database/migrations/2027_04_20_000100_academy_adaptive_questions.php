<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 42.2: question levels and review status, and every answer a person gives. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_quiz_questions', function (Blueprint $table): void {
            $table->unsignedTinyInteger('level')->default(1); // 1 easy, 2 medium, 3 hard
            $table->string('status', 10)->default('live'); // live, review (AI-written, waiting for a person), rejected
            $table->string('source', 10)->default('hq'); // starter, hq, ai
            $table->index(['lesson_id', 'status', 'level']);
        });

        Schema::create('academy_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained('academy_lessons')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('academy_quiz_questions')->cascadeOnDelete();
            $table->boolean('correct');
            $table->unsignedTinyInteger('level');
            $table->timestamp('answered_at');
            $table->index(['user_id', 'lesson_id', 'answered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academy_answers');
        Schema::table('academy_quiz_questions', function (Blueprint $table): void {
            $table->dropIndex(['lesson_id', 'status', 'level']);
            $table->dropColumn(['level', 'status', 'source']);
        });
    }
};
