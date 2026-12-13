<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 33.4: follow-up plans (automations): a trigger, then steps, stopping when the person responds. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // an agent's own plan
            $table->string('key', 40)->nullable(); // a ready-made plan
            $table->string('name', 120);
            $table->string('trigger', 30);
            $table->json('steps');
            $table->boolean('active')->default(true);
            $table->timestamp('approved_at')->nullable(); // nothing sends until a principal approves the wording
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agency_id', 'key']);
        });
        Schema::create('plan_enrolments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('follow_up_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('pipeline_deal_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('step')->default(0);
            $table->timestamp('next_at')->nullable();
            $table->string('status', 10)->default('active'); // active, done, stopped
            $table->string('stop_reason', 120)->nullable();
            $table->timestamp('started_at');
            $table->timestamps();
            $table->index(['status', 'next_at']);
            $table->index(['contact_id', 'status']);
        });
        Schema::create('plan_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_enrolment_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('step');
            $table->string('type', 8); // email, sms, task
            $table->string('result', 8); // sent, skipped
            $table->string('detail', 200)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_sends');
        Schema::dropIfExists('plan_enrolments');
        Schema::dropIfExists('follow_up_plans');
    }
};
