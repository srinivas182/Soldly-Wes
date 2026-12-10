<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 14.5: the AI agent copilot. Every request is metered; prompt and answer text are kept 30
 * days for support, then deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('copilot_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 20); // draft, ask, search, brief, notes, follow_ups, offers
            $table->string('status', 14)->default('done'); // done, transcribing, failed
            $table->boolean('counted')->default(true); // false for the brief and searches (decision 4)
            $table->string('model', 120)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->json('sources')->nullable();
            $table->string('outcome', 10)->nullable(); // used, edited, discarded
            $table->text('prompt')->nullable(); // deleted after 30 days
            $table->text('answer')->nullable(); // deleted after 30 days
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'created_at']);
            $table->index(['user_id', 'feature', 'created_at']);
        });

        Schema::create('copilot_topups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('requests');
            $table->unsignedInteger('price_cents');
            $table->string('period', 7); // YYYY-MM it can be used in
            $table->foreignId('bought_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stripe_invoice_item', 80)->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'period']);
        });

        Schema::create('copilot_saved_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->json('query');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('copilot_saved_searches');
        Schema::dropIfExists('copilot_topups');
        Schema::dropIfExists('copilot_requests');
    }
};
