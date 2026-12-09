<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 9.3: matching and demand. Every live listing's score against every live saved search
 * (kept fresh through the outbox), and the homes sellers and agencies send to matched buyers who
 * asked to hear from them: invitations to live listings and pre-market previews.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('buyer_search_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->json('reasons')->nullable();
            $table->timestamp('computed_at');
            $table->unique(['listing_id', 'buyer_search_id']);
            $table->index(['listing_id', 'score']);
            $table->index(['user_id', 'score']);
        });

        Schema::create('buyer_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // the buyer; never shown to the sender
            $table->foreignId('buyer_search_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10); // invite, preview
            $table->unsignedTinyInteger('score');
            $table->json('reasons')->nullable();
            $table->char('token', 32)->unique();
            $table->string('status', 10)->default('sent'); // sent, opened, replied, declined
            $table->timestamp('sent_at');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->foreignId('enquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['listing_id', 'user_id', 'kind']);
            $table->index(['user_id', 'sent_at']);
            $table->index(['listing_id', 'kind', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buyer_invitations');
        Schema::dropIfExists('match_scores');
    }
};
