<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 42.4: lesson scripts and HeyGen videos stored in our own storage; practice scenarios per course. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_lessons', function (Blueprint $table): void {
            $table->text('script')->nullable(); // what the presenter says
            $table->string('video_status', 12)->nullable(); // queued, rendering, ready, failed
            $table->string('video_job', 64)->nullable(); // HeyGen's video id while rendering
            $table->string('video_path', 255)->nullable(); // our stored file (provider "hosted")
            $table->string('thumb_path', 255)->nullable();
            $table->unsignedInteger('video_seconds')->nullable();
            $table->string('video_error', 300)->nullable();
        });

        Schema::create('academy_course_scenarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('academy_courses')->cascadeOnDelete();
            $table->string('label', 80);
            $table->string('role', 20); // vendor, buyer, principal, candidate
            $table->string('blurb', 300);
            $table->text('brief');
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academy_course_scenarios');
        Schema::table('academy_lessons', function (Blueprint $table): void {
            $table->dropColumn(['script', 'video_status', 'video_job', 'video_path', 'thumb_path', 'video_seconds', 'video_error']);
        });
    }
};
