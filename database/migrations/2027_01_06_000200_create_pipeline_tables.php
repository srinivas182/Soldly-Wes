<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 11.2: what happened on each prospect, and appraisal visits. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pipeline_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pipeline_deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20); // note, call, email, sms, meeting, appraisal, stage
            $table->text('body');
            $table->timestamp('happened_at');
            $table->timestamps();
            $table->index(['pipeline_deal_id', 'happened_at']);
        });
        Schema::create('appraisals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pipeline_deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->unsignedSmallInteger('minutes')->default(45);
            $table->string('location', 200);
            $table->json('checklist')->nullable();
            $table->text('outcome')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['agent_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appraisals');
        Schema::dropIfExists('pipeline_activities');
    }
};
