<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 8.2: tracked sharing. Each buyer gets one private link per listing (opened only after a
 * code to their mobile). Every document version given through it is recorded: when it was given,
 * opened, downloaded and acknowledged, and whether a newer version has replaced it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('sharing', 12)->default('private')->after('title'); // private, on_request, buyers
        });

        Schema::create('disclosure_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('offer_id')->nullable()->constrained()->nullOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->string('name', 190);
            $table->string('email', 190)->nullable();
            $table->string('mobile', 20);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('first_opened_at')->nullable();
            $table->timestamp('last_opened_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['listing_id', 'contact_id']);
        });

        Schema::create('document_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disclosure_link_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_version_id')->constrained()->cascadeOnDelete();
            $table->timestamp('given_at');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->string('ack_ip', 45)->nullable();
            $table->string('ack_agent', 255)->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();
            $table->unique(['disclosure_link_id', 'document_version_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_shares');
        Schema::dropIfExists('disclosure_links');
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('sharing');
        });
    }
};
