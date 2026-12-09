<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 8.1: the state compliance checklist for each listing, and the document vault behind it.
 * Documents are versioned; every version keeps its SHA-256 hash, and the file itself is stored
 * encrypted. Items are made from config/compliance.php for the listing's state and property.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 30);
            $table->string('title', 190);
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['listing_id', 'kind']);
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('disk', 30);
            $table->string('path', 255);
            $table->string('original_name', 200);
            $table->string('mime', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->date('issued_on')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('uploaded_role', 20); // seller, agent, vendor, conveyancer
            $table->string('uploaded_name', 190)->nullable();
            $table->timestamp('scanned_at')->nullable();
            $table->string('scan_result', 30)->nullable(); // clean, unscanned
            $table->timestamp('created_at')->nullable();
            $table->unique(['document_id', 'version']);
        });

        Schema::create('compliance_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->string('rule', 60);
            $table->string('status', 20)->default('todo'); // todo, ordered, done, not_applicable
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 500)->nullable();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('overridden_at')->nullable();
            $table->foreignId('overridden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('override_reason', 500)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->unique(['listing_id', 'rule']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compliance_items');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
    }
};
