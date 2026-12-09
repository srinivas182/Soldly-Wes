<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 11.4: online listing authorities (agency agreements) with each state's rules. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_authorities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pipeline_deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('proposal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->string('state', 3);
            $table->string('form', 10)->default('soldly'); // soldly, upload
            $table->string('authority_type', 12); // sole, exclusive, general, auction
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedBigInteger('price_low')->nullable();
            $table->unsignedBigInteger('price_high')->nullable();
            $table->json('comparables')->nullable();
            $table->decimal('commission_percent', 5, 2);
            $table->string('commission_note', 300)->nullable();
            $table->json('marketing')->nullable();
            $table->text('disclosures')->nullable();
            $table->json('owners');
            $table->string('title_reference', 60)->nullable();
            $table->string('status', 16)->default('draft'); // draft, guide_sent, signing, signed, cancelled
            $table->timestamp('guide_sent_at')->nullable();
            $table->timestamp('signing_opens_at')->nullable();
            $table->boolean('cooling_off_waived')->default(false);
            $table->timestamp('cooling_off_ends_at')->nullable();
            $table->boolean('guide_confirmed')->default(false);
            $table->foreignId('envelope_id')->nullable()->constrained()->nullOnDelete();
            $table->string('upload_path')->nullable();
            $table->json('price_changes')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'status']);
            $table->index(['ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_authorities');
    }
};
