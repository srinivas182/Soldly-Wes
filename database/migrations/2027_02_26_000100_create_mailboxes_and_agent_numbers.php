<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 33.6: the agent's own mailbox (Gmail or Microsoft 365), own text number, and email delivery reports. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 12); // google, microsoft
            $table->string('account_email', 190)->nullable();
            $table->text('tokens'); // encrypted
            $table->boolean('send_from')->default(true);
            $table->timestamp('synced_through')->nullable();
            $table->string('status', 12)->default('active'); // active, reconnect
            $table->string('last_error', 200)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'user_id']);
        });
        Schema::create('contact_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mail_connection_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_id', 190);
            $table->string('thread_id', 190)->nullable();
            $table->string('direction', 3); // in, out
            $table->string('subject', 250)->nullable();
            $table->string('snippet', 500)->nullable();
            $table->timestamp('sent_at');
            $table->boolean('private')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'provider_id', 'contact_id']);
            $table->index(['contact_id', 'sent_at']);
            $table->index(['user_id', 'thread_id']);
        });
        Schema::create('agent_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20)->unique();
            $table->string('sid', 64);
            $table->string('status', 10)->default('active'); // active, released
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
        Schema::table('contacts', function (Blueprint $table) {
            $table->timestamp('email_bounced_at')->nullable();
        });
        Schema::table('newsletter_recipients', function (Blueprint $table) {
            $table->string('ses_message_id', 120)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('newsletter_recipients', fn (Blueprint $table) => $table->dropColumn('ses_message_id'));
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn('email_bounced_at'));
        Schema::dropIfExists('agent_numbers');
        Schema::dropIfExists('contact_emails');
        Schema::dropIfExists('mail_connections');
    }
};
