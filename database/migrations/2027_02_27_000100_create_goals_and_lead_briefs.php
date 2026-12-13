<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 33.7: monthly goals for agents, and an AI brief on every new lead and booking. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7); // 2027-04
            $table->unsignedInteger('calls')->default(0);
            $table->unsignedInteger('appraisals')->default(0);
            $table->unsignedInteger('listings')->default(0);
            $table->unsignedInteger('sales')->default(0);
            $table->unsignedBigInteger('commission_cents')->default(0);
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agency_id', 'user_id', 'period']);
        });
        Schema::create('lead_briefs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // the agent it's for
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject_type', 16); // conversation, deal, booking
            $table->unsignedBigInteger('subject_id');
            $table->json('brief');
            $table->string('model', 80)->nullable();
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id']);
            $table->index(['contact_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_briefs');
        Schema::dropIfExists('agent_goals');
    }
};
