<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 17.4: approved tenancies handed to the agency's property management software. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenancy_handoffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20); // propertyme, console
            $table->string('status', 12)->default('queued'); // queued, sent, failed
            $table->string('remote_id', 120)->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['rental_application_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenancy_handoffs');
    }
};
