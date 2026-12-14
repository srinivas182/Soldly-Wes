<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** AI credits, rewards for ideas and problems, shout-outs and founding contributors (Sprint 35.2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_credit_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->integer('amount');               // + earned or given, - spent or expired
            $table->unsignedInteger('remaining')->default(0); // for earned credits: how many are still unspent
            $table->string('reason', 24);            // idea_shipped, problem_confirmed, security_confirmed, hq_grant, ai_use, expired
            $table->string('note', 200)->nullable();
            $table->foreignId('idea_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'expires_at']);
        });
        Schema::table('ideas', function (Blueprint $table): void {
            $table->timestamp('rewarded_at')->nullable();
            $table->string('shoutout', 8)->nullable(); // asked, yes, no
            $table->text('shoutout_post')->nullable();
            $table->timestamp('shoutout_posted_at')->nullable();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('founding_contributor_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('founding_contributor_at');
        });
        Schema::table('ideas', function (Blueprint $table): void {
            $table->dropColumn(['rewarded_at', 'shoutout', 'shoutout_post', 'shoutout_posted_at']);
        });
        Schema::dropIfExists('ai_credit_entries');
    }
};
