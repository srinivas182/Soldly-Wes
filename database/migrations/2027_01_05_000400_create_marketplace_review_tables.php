<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 10.4: verified reviews, nightly ranking snapshots and the monthly Assisted statements. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('help_task_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('stars');
            $table->string('text', 600)->nullable();
            $table->string('task_type', 30);
            $table->string('suburb', 100)->nullable();
            $table->string('status', 12)->default('live'); // live, reported, removed
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('report_reason', 300)->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->string('removed_reason', 300)->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['agency_id', 'status']);
        });
        Schema::create('marketplace_rank_snapshots', function (Blueprint $table) {
            $table->id();
            $table->date('taken_on');
            $table->foreignId('suburb_id')->constrained()->cascadeOnDelete();
            $table->string('task_type', 30);
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->decimal('score', 5, 1);
            $table->unique(['taken_on', 'suburb_id', 'task_type', 'agency_id'], 'marketplace_rank_unique');
            $table->index(['agency_id', 'taken_on']);
        });
        Schema::create('marketplace_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->unsignedInteger('jobs');
            $table->unsignedInteger('gross_cents');
            $table->unsignedInteger('fee_cents');
            $table->unsignedInteger('payable_cents');
            $table->json('lines');
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agency_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_statements');
        Schema::dropIfExists('marketplace_rank_snapshots');
        Schema::dropIfExists('agency_reviews');
    }
};
