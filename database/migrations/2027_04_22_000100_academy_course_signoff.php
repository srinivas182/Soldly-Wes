<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 42.5: who checked a course's content (law and facts) before videos are made, and when. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_courses', function (Blueprint $table): void {
            $table->string('reviewed_by', 120)->nullable();
            $table->timestamp('reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('academy_courses', function (Blueprint $table): void {
            $table->dropColumn(['reviewed_by', 'reviewed_at']);
        });
    }
};
