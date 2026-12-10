<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 14.1: two-way sync with the agency's own CRM (VaultRE, Rex, AgentBox, MRI Eagle).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_connections', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // in the webhook address
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_id')->nullable()->constrained('offices')->nullOnDelete(); // AgentBox: one per office
            $table->string('crm', 20); // vaultre, rex, agentbox, eagle
            $table->string('status', 20)->default('setup'); // setup, previewing, syncing, active, paused, failing, disconnected
            $table->text('credentials')->nullable(); // encrypted
            $table->string('account_name', 160)->nullable();
            $table->string('remote_account_id', 64)->nullable(); // VaultRE webhooks name the account
            $table->json('scopes')->nullable();
            $table->json('directions')->nullable(); // record type => both, to_crm, from_crm, off
            $table->string('cursor', 190)->nullable(); // "changed since" for polling
            $table->string('webhook_secret', 120)->nullable();
            $table->json('preview')->nullable();
            $table->json('progress')->nullable();
            $table->timestamp('first_sync_at')->nullable();
            $table->timestamp('undo_until')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('failing_since')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['agency_id', 'crm']);
            $table->index(['crm', 'remote_account_id']);
        });

        Schema::create('crm_user_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crm_connection_id')->constrained()->cascadeOnDelete();
            $table->string('remote_id', 64);
            $table->string('name', 160)->nullable();
            $table->string('email', 190)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['crm_connection_id', 'remote_id']);
        });

        Schema::create('crm_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crm_connection_id')->constrained()->cascadeOnDelete();
            $table->string('local_type', 20); // contact, listing, deal, note
            $table->unsignedBigInteger('local_id');
            $table->string('remote_type', 30);
            $table->string('remote_id', 64);
            $table->json('local_values')->nullable(); // what each side held at the last sync
            $table->json('remote_values')->nullable();
            $table->boolean('from_first_sync')->default(false);
            $table->boolean('created_locally_by_sync')->default(false);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['crm_connection_id', 'local_type', 'local_id']);
            $table->unique(['crm_connection_id', 'remote_type', 'remote_id']);
        });

        Schema::create('crm_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crm_connection_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 8); // in, out
            $table->string('record_type', 20);
            $table->unsignedBigInteger('local_id')->nullable();
            $table->string('remote_id', 64)->nullable();
            $table->string('label', 190)->nullable(); // "Contact: Bea Lee"
            $table->json('fields')->nullable();
            $table->string('result', 12); // done, failed, skipped, conflict
            $table->string('message', 500)->nullable();
            $table->string('fix_url', 190)->nullable();
            $table->unsignedSmallInteger('attempts')->default(1);
            $table->json('retry')->nullable(); // how to send it again
            $table->timestamp('created_at')->useCurrent();
            $table->index(['crm_connection_id', 'created_at']);
            $table->index(['crm_connection_id', 'result']);
        });

        Schema::create('crm_conflicts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crm_connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crm_link_id')->constrained()->cascadeOnDelete();
            $table->string('field', 40);
            $table->text('local_value')->nullable();
            $table->text('remote_value')->nullable();
            $table->string('kept', 8); // local, remote
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('crm_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crm_connection_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12); // match, deleted
            $table->string('record_type', 20);
            $table->string('remote_id', 64)->nullable();
            $table->unsignedBigInteger('local_id')->nullable();
            $table->string('side', 8)->nullable(); // deleted on: local, remote
            $table->json('remote_values')->nullable();
            $table->string('summary', 300);
            $table->string('outcome', 12)->nullable(); // merged, separate, archived, kept
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['crm_connection_id', 'resolved_at']);
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->timestamp('external_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn('external_updated_at'));
        Schema::dropIfExists('crm_reviews');
        Schema::dropIfExists('crm_conflicts');
        Schema::dropIfExists('crm_changes');
        Schema::dropIfExists('crm_links');
        Schema::dropIfExists('crm_user_links');
        Schema::dropIfExists('crm_connections');
    }
};
