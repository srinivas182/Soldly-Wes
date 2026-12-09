<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 10.2: Get Help tasks. A seller books a fixed-price task; it is offered to agencies in
 * shortlist order (or several at once when urgent), signed as a task agreement, and charged to the
 * agency's own Stripe account only when the seller confirms it is done.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('price_estimate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('suburb_id')->nullable()->constrained()->nullOnDelete();
            $table->string('address', 255);
            $table->string('state', 3);
            $table->string('task_type', 30);
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('price_cents')->default(0);
            $table->unsignedInteger('fee_cents')->default(0);
            $table->boolean('assisted')->default(false);
            $table->boolean('urgent')->default(false);
            $table->timestamp('scheduled_for')->nullable();
            $table->date('due_by')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->string('seller_mobile', 20)->nullable();
            // requested, offered, accepted, agreement_sent, booked, done, confirmed, disputed, cancelled, unmatched, payment_failed
            $table->string('status', 16)->default('requested');
            $table->string('stripe_customer_id', 60)->nullable();
            $table->string('stripe_payment_method', 60)->nullable();
            $table->string('stripe_payment_intent', 60)->nullable();
            $table->unsignedInteger('charged_cents')->default(0);
            $table->unsignedInteger('refunded_cents')->default(0);
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('envelope_id')->nullable()->constrained()->nullOnDelete();
            $table->string('agreement_path', 255)->nullable();
            $table->timestamp('agreement_accepted_at')->nullable();
            $table->timestamp('agreement_due_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('booked_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->string('done_note', 2000)->nullable();
            $table->json('proof')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by', 10)->nullable(); // seller, agency, soldly
            $table->string('cancel_reason', 300)->nullable();
            $table->timestamp('disputed_at')->nullable();
            $table->string('dispute_reason', 1000)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution', 300)->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'status']);
            $table->index(['seller_id', 'status']);
        });

        Schema::create('help_task_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('help_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rank');
            $table->unsignedInteger('price_cents');
            $table->json('score')->nullable();
            $table->timestamp('offered_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('response', 10)->default('waiting'); // waiting, accepted, declined, missed, withdrawn
            $table->timestamp('responded_at')->nullable();
            $table->string('decline_reason', 300)->nullable();
            $table->timestamps();
            $table->unique(['help_task_id', 'agency_id']);
            $table->index(['agency_id', 'response']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_task_offers');
        Schema::dropIfExists('help_tasks');
    }
};
