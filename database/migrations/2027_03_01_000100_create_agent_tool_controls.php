<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 33.9: agency and HQ controls over the agent tools. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_tool_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // null: everyone in the agency
            $table->string('tool', 16);
            $table->boolean('enabled');
            $table->timestamps();
            $table->unique(['agency_id', 'user_id', 'tool']);
        });
        Schema::create('agency_controls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('ad_budget_per_agent_cents')->nullable(); // a month
            $table->unsignedInteger('texts_per_agent')->nullable(); // a month
            $table->json('spend_without_approval')->nullable(); // user ids
            $table->boolean('newsletter_approval')->default(false);
            $table->timestamp('sending_paused_at')->nullable(); // HQ: too many unsubscribes or complaints
            $table->string('sending_paused_reason', 300)->nullable();
            $table->timestamps();
        });
        Schema::create('tool_suspensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // null: the whole agency
            $table->string('reason', 300);
            $table->foreignId('by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('lifted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('contact_export_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('waiting'); // waiting, approved, refused, used
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
        Schema::table('newsletters', function (Blueprint $table) {
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('newsletters', fn (Blueprint $table) => $table->dropConstrainedForeignId('approved_by'));
        Schema::dropIfExists('contact_export_requests');
        Schema::dropIfExists('tool_suspensions');
        Schema::dropIfExists('agency_controls');
        Schema::dropIfExists('agent_tool_settings');
    }
};
