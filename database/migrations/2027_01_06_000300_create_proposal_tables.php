<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 11.3: digital proposals, the agency's template, and section views. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposal_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('intro')->nullable();
            $table->text('about')->nullable();
            $table->string('method_of_sale', 30)->default('private_treaty');
            $table->json('marketing')->nullable(); // [{item, cost_cents}]
            $table->decimal('commission_percent', 5, 2)->nullable();
            $table->text('fees_note')->nullable();
            $table->timestamps();
        });
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pipeline_deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->string('status', 20)->default('draft'); // draft, sent, accepted, declined, withdrawn
            $table->text('intro')->nullable();
            $table->text('about')->nullable();
            $table->string('method_of_sale', 30);
            $table->unsignedBigInteger('price_low')->nullable();
            $table->unsignedBigInteger('price_high')->nullable();
            $table->json('comparables')->nullable();
            $table->json('marketing')->nullable();
            $table->decimal('commission_percent', 5, 2)->nullable();
            $table->text('fees_note')->nullable();
            $table->json('demand')->nullable();
            $table->json('reviews')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('first_viewed_at')->nullable();
            $table->timestamp('last_viewed_at')->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamp('accepted_at')->nullable();
            $table->string('accepted_name', 120)->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'status']);
        });
        Schema::create('proposal_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->string('section', 30);
            $table->unsignedInteger('seconds')->default(0);
            $table->string('device', 10); // phone, tablet, computer
            $table->timestamp('created_at')->nullable();
            $table->index(['proposal_id', 'section']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposal_views');
        Schema::dropIfExists('proposals');
        Schema::dropIfExists('proposal_templates');
    }
};
