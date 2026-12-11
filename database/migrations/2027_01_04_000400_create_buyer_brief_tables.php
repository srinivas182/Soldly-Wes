<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 9.5: buyer-wanted briefs. A buyer (or a licensed buyer's agent for a client) says what
 * they want; sellers and agencies in those suburbs see it without names or contact details and
 * reply with a home through SoldSolo. The buyer decides whether to reveal themselves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buyer_briefs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('posted_as', 10)->default('buyer'); // buyer, agent
            $table->string('agent_licence', 40)->nullable();
            $table->string('agent_licence_state', 3)->nullable();
            $table->timestamp('licence_verified_at')->nullable();
            $table->foreignId('licence_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('property_types')->nullable();
            $table->unsignedTinyInteger('min_bedrooms')->nullable();
            $table->unsignedInteger('max_price')->nullable();
            $table->json('features')->nullable();
            $table->string('finance', 12)->default('not_yet'); // preapproved, cash, arranging, not_yet
            $table->string('timing', 12)->default('3_months'); // now, 3_months, 6_months, exploring
            $table->string('note', 500)->nullable();
            $table->string('status', 10)->default('live'); // live, paused, expired, removed
            $table->timestamp('expires_at');
            $table->unsignedSmallInteger('reports')->default(0);
            $table->timestamps();
            $table->index(['status', 'expires_at']);
        });

        Schema::create('buyer_brief_suburb', function (Blueprint $table) {
            $table->foreignId('buyer_brief_id')->constrained()->cascadeOnDelete();
            $table->foreignId('suburb_id')->constrained()->cascadeOnDelete();
            $table->primary(['buyer_brief_id', 'suburb_id']);
        });

        Schema::create('brief_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_brief_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10); // listing, preview, offmarket
            $table->string('text', 1000)->nullable();
            $table->string('status', 12)->default('sent'); // sent, seen, accepted, declined, reported, removed
            $table->timestamp('seen_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->string('report_reason', 300)->nullable();
            $table->foreignId('enquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['buyer_brief_id', 'sender_user_id']);
            $table->index(['sender_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brief_replies');
        Schema::dropIfExists('buyer_brief_suburb');
        Schema::dropIfExists('buyer_briefs');
    }
};
