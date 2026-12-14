<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The Academy (Sprint 41.1): courses by HQ (agency_id null) or an agency, lessons with a YouTube or Vimeo video, quizzes, progress. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academy_courses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete(); // null: HQ's common course
            $table->string('title', 120);
            $table->string('slug', 140);
            $table->string('summary', 400)->nullable();
            $table->string('topic', 30); // selling, negotiation, upselling, market, interviews, prospecting, buyers
            $table->string('level', 20)->default('core'); // starter, core, advanced
            $table->string('status', 20)->default('draft'); // draft, published
            $table->boolean('ai_draft')->default(false); // written by the AI builder and not yet edited
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agency_id', 'slug']);
            $table->index(['status', 'agency_id']);
        });

        Schema::create('academy_lessons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('academy_courses')->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('body')->nullable(); // plain text with blank-line paragraphs and "- " lists
            $table->string('video_provider', 10)->nullable(); // youtube or vimeo
            $table->string('video_id', 40)->nullable();
            $table->unsignedSmallInteger('minutes')->default(5);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('academy_quiz_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lesson_id')->constrained('academy_lessons')->cascadeOnDelete();
            $table->string('question', 300);
            $table->json('options'); // 2-5 strings
            $table->unsignedTinyInteger('answer'); // index into options
            $table->string('explanation', 400)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('academy_progress', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained('academy_lessons')->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete(); // the agency the person learnt with (team progress)
            $table->unsignedTinyInteger('quiz_score')->nullable(); // percent, best attempt
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'lesson_id']);
            $table->index(['agency_id', 'completed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academy_progress');
        Schema::dropIfExists('academy_quiz_questions');
        Schema::dropIfExists('academy_lessons');
        Schema::dropIfExists('academy_courses');
    }
};
