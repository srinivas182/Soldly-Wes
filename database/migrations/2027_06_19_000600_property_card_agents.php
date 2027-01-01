<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 72.8: an agent starts a Property Card at an appraisal and sends it to the owner.
 * Until the owner says "Yes, this is my home" the card has no owner; the agent who started it holds it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_cards', function (Blueprint $table): void {
            // two-step: owner_id only becomes nullable (a wider column); the release before always writes it, so both work.
            $table->foreignId('owner_id')->nullable()->change();
            $table->foreignId('agent_id')->nullable()->after('owner_id')->constrained('users')->nullOnDelete();
            $table->foreignId('agency_id')->nullable()->after('agent_id')->constrained('agencies')->nullOnDelete();
            $table->foreignId('pipeline_deal_id')->nullable()->after('agency_id')->constrained('pipeline_deals')->nullOnDelete();
            $table->string('invite_name', 120)->nullable();
            $table->string('invite_email', 190)->nullable();
            $table->timestamp('owner_said_yes_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->index(['invite_email', 'claimed_at']);
            $table->index(['agent_id', 'claimed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('property_cards', function (Blueprint $table): void {
            $table->dropIndex(['invite_email', 'claimed_at']);
            $table->dropIndex(['agent_id', 'claimed_at']);
            $table->dropConstrainedForeignId('pipeline_deal_id');
            $table->dropConstrainedForeignId('agency_id');
            $table->dropConstrainedForeignId('agent_id');
            $table->dropColumn(['invite_name', 'invite_email', 'owner_said_yes_at', 'sent_at', 'claimed_at']);
        });
    }
};
