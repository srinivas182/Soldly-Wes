<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ideas, problems and What's new: built once, shipped to everyone (Sprint 35.1). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ideas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->string('area', 10);      // where it was sent from: agency, agent, seller
            $table->string('audience', 10);  // whose board it is on: pro (agencies and agents) or seller
            $table->string('kind', 10);      // idea, problem, security
            $table->string('title', 160);
            $table->text('body');
            $table->string('page', 300)->nullable(); // the page a problem was reported from (path only)
            $table->json('context')->nullable();     // browser, screen size, last error on the page
            $table->string('screenshot_path')->nullable();
            $table->string('status', 16)->default('new');
            $table->text('status_note')->nullable(); // the reason everyone sees when declined
            $table->foreignId('merged_into_id')->nullable()->constrained('ideas')->nullOnDelete();
            $table->unsignedInteger('votes_count')->default(0);
            $table->boolean('share_name')->default(false); // the sender agreed to be named
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('hidden_at')->nullable();   // taken off the board by HQ
            $table->timestamps();
            $table->index(['audience', 'kind', 'status']);
        });
        Schema::create('idea_votes', function (Blueprint $table): void {
            $table->foreignId('idea_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['idea_id', 'user_id']);
        });
        Schema::create('idea_followers', function (Blueprint $table): void {
            $table->foreignId('idea_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['idea_id', 'user_id']);
        });
        Schema::create('releases', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 160);
            $table->text('body');
            $table->string('audience', 10)->default('everyone'); // everyone, pro, seller
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('published_at');
        });
        Schema::create('idea_release', function (Blueprint $table): void {
            $table->foreignId('idea_id')->constrained()->cascadeOnDelete();
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            $table->primary(['idea_id', 'release_id']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('whats_new_read_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('whats_new_read_at');
        });
        Schema::dropIfExists('idea_release');
        Schema::dropIfExists('releases');
        Schema::dropIfExists('idea_followers');
        Schema::dropIfExists('idea_votes');
        Schema::dropIfExists('ideas');
    }
};
