<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 8.4: electronic signing. An envelope sends one vault document to signers in order. Each
 * signer confirms their mobile with a code, consents to signing electronically, views the document
 * and signs. Every step is an event. The finished PDF carries a signature page and a signing
 * certificate, and is sealed with SoldSolo's signing certificate so any later change shows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('envelopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_version_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // contract, offer_acceptance, disclosure, other
            $table->string('title', 190);
            $table->string('status', 12)->default('sent'); // sent, completed, declined, voided
            $table->boolean('initial_pages')->default(false);
            $table->foreignId('signed_version_id')->nullable()->constrained('document_versions')->nullOnDelete();
            $table->char('sealed_sha256', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['listing_id', 'status']);
        });

        Schema::create('envelope_signers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('envelope_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->string('role', 20); // buyer, seller, vendor, agent, other
            $table->string('name', 190);
            $table->string('email', 190);
            $table->string('mobile', 20);
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('mobile_verified_at')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('consented_at')->nullable();
            $table->text('consent_text')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->string('signature_type', 10)->nullable(); // typed, drawn
            $table->string('signature_text', 190)->nullable();
            $table->mediumText('signature_image')->nullable(); // drawn signature, a PNG data URL
            $table->char('document_sha256', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->string('decline_reason', 500)->nullable();
            $table->unsignedTinyInteger('reminders')->default(0);
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('envelope_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('envelope_id')->constrained()->cascadeOnDelete();
            $table->foreignId('envelope_signer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40);
            $table->json('detail')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('envelope_events');
        Schema::dropIfExists('envelope_signers');
        Schema::dropIfExists('envelopes');
    }
};
