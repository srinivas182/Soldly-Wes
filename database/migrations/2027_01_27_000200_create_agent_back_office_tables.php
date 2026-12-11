<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 14.4: the agent back office ("My day"): tasks, calendar sync and commission splits.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // who does it
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->text('notes')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->string('repeat', 12)->default('none'); // none, daily, weekly, fortnightly, monthly
            $table->string('about_type', 12)->nullable(); // contact, listing, deal
            $table->unsignedBigInteger('about_id')->nullable();
            $table->string('source', 12)->default('agent'); // agent, copilot, rule, crm, calendar
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'done_at', 'due_at']);
            $table->index(['about_type', 'about_id']);
        });

        Schema::create('calendar_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 12); // google, microsoft
            $table->string('account_email', 190)->nullable();
            $table->text('tokens'); // encrypted: access, refresh, expires_at
            $table->string('calendar_id', 190)->default('primary');
            $table->text('sync_token')->nullable();
            $table->string('status', 12)->default('active'); // active, failing, disconnected
            $table->string('last_error', 300)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'provider']);
        });

        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('calendar_connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider_event_id', 255);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('busy')->default(true);
            $table->string('title', 200)->nullable(); // never stored for private events
            $table->string('source_type', 12)->nullable(); // inspection, appraisal: one of SoldSolo's own
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_hash', 64)->nullable(); // what SoldSolo last sent
            $table->timestamps();
            $table->unique(['calendar_connection_id', 'provider_event_id']);
            $table->index(['user_id', 'starts_at']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('commission_splits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('percent', 5, 2); // the agent's share of the agency's commission
            $table->date('from_date');
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['agency_id', 'user_id', 'from_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_splits');
        Schema::dropIfExists('calendar_events');
        Schema::dropIfExists('calendar_connections');
        Schema::dropIfExists('tasks');
    }
};
