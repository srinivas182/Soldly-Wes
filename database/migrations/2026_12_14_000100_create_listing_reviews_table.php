<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 2.5: the approval queue. One row per submission of a listing for review. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            // Empty means the SoldSolo team (with its licensed partner agency) reviews it.
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->index(); // pending | approved | changes_requested | withdrawn
            $table->json('checks')->nullable();
            $table->text('reason')->nullable();
            $table->json('portals')->nullable();
            $table->foreignId('contact_agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at');
            $table->timestamp('due_at')->index();
            $table->timestamp('reminded_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['agency_id', 'status']);
            $table->index(['listing_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_reviews');
    }
};
