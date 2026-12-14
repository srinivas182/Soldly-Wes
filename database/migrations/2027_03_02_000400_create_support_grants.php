<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Assisted moves: an agency lets Soldly's team do the move steps for a time it controls (Sprint 34.5). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes'); // what the agency wants done
            $table->json('scope');  // contacts, listings, team, agents, checks
            $table->string('status', 10)->default('active'); // active, ended, expired
            $table->timestamp('access_until');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('renewals')->default(0);
            $table->unsignedInteger('price_cents')->default(0); // free while we launch
            $table->timestamp('more_time_requested_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('summary_sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'access_until']);
            $table->index(['agency_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_grants');
    }
};
