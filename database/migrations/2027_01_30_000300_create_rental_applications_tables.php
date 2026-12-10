<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 17.3: reusable online rental applications. */
return new class extends Migration
{
    public function up(): void
    {
        // A renter's saved application, reused for every home they apply for.
        Schema::create('rental_applicants', function (Blueprint $table) {
            $table->id();
            $table->string('email', 190)->unique();
            $table->string('name', 120)->nullable();
            $table->string('mobile', 30)->nullable();
            $table->json('profile')->nullable(); // address, occupants, pets, employment, income, history, about
            $table->foreignId('buyer_verification_id')->nullable()->constrained()->nullOnDelete(); // the ID check result (never the ID itself)
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
        Schema::create('rental_application_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_applicant_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // payslip, bank_statement, reference, id_supporting, other
            $table->string('original_name', 200);
            $table->string('mime', 100);
            $table->unsignedInteger('size_bytes');
            $table->string('disk', 40);
            $table->string('path');
            $table->timestamp('delete_after')->nullable(); // 90 days after the last decision that used it
            $table->timestamp('removed_at')->nullable(); // taken off the saved list; the file goes once no open application uses it
            $table->timestamp('file_deleted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('rental_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rental_applicant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('submitted'); // submitted, shortlisted, approved, declined, withdrawn
            $table->json('snapshot'); // the application as it was sent
            $table->json('document_ids')->nullable();
            $table->date('move_in_on')->nullable();
            $table->unsignedSmallInteger('lease_months')->nullable();
            $table->unsignedInteger('rent_per_week')->nullable();
            $table->text('message')->nullable();
            $table->boolean('id_verified')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_message')->nullable();
            $table->timestamps();
            $table->unique(['listing_id', 'rental_applicant_id']);
            $table->index(['listing_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_applications');
        Schema::dropIfExists('rental_application_documents');
        Schema::dropIfExists('rental_applicants');
    }
};
