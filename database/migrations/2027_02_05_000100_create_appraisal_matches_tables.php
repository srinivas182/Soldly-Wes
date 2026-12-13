<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Match me with agents" on the main site (Sprint 29.5): an owner's appraisal request offered to
 * every directory agent who covers the suburb; the first three to accept get the owner's details.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appraisal_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('suburb_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('email', 190);
            $table->string('phone', 32)->nullable();
            $table->string('address', 200);
            $table->string('property_type', 30)->nullable();
            $table->string('timing', 60)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 12)->default('open'); // open, filled, closed
            $table->unsignedTinyInteger('accepted_count')->default(0);
            $table->timestamp('due_at'); // the owner hears if nobody has accepted by then
            $table->timestamp('closes_at');
            $table->timestamp('owner_told_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'due_at']);
        });

        Schema::create('appraisal_match_agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appraisal_match_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('offered'); // offered, accepted, declined, taken
            $table->timestamp('answered_at')->nullable();
            $table->foreignId('pipeline_deal_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['appraisal_match_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appraisal_match_agents');
        Schema::dropIfExists('appraisal_matches');
    }
};
