<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 7.1: written offers from buyers. Each offer keeps every version (buyer updates and seller
 * counters) so the history is never lost; the listing's settings say how offers are taken.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->string('token', 40)->unique();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            // submitted, countered, accepted, declined, withdrawn, expired, lapsed
            $table->string('status', 12)->default('submitted');
            $table->string('awaiting', 6)->default('seller'); // seller, buyer, none
            $table->string('source', 10)->default('web'); // web, entered
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->timestamp('open_until')->nullable();
            $table->timestamp('buyer_confirmed_at')->nullable();
            $table->timestamp('mobile_verified_at')->nullable();
            $table->timestamp('deferred_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['listing_id', 'status']);
        });

        Schema::create('offer_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->unsignedBigInteger('price_cents');
            $table->unsignedBigInteger('deposit_cents')->nullable();
            $table->decimal('deposit_percent', 5, 2)->nullable();
            $table->unsignedSmallInteger('settlement_days')->nullable();
            $table->json('conditions')->nullable();
            $table->text('inclusions')->nullable();
            $table->text('exclusions')->nullable();
            $table->json('buyer_names')->nullable();
            $table->string('conveyancer', 190)->nullable();
            $table->text('message')->nullable();
            $table->timestamp('open_until')->nullable();
            $table->string('made_by', 8); // buyer, seller, agent, vendor
            $table->foreignId('made_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['offer_id', 'number']);
        });

        Schema::create('listing_offer_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('accepting')->default(true);
            $table->boolean('pre_auction')->default(false);
            $table->string('transparency', 8)->default('hidden'); // hidden, rank, highest
            $table->boolean('require_id')->default(false);
            $table->string('vendor_mode', 16)->default('agent_responds'); // agent_responds, vendor_responds
            $table->json('vendor_instructions')->nullable();
            $table->boolean('notify_earlier')->default(true);
            $table->timestamp('closes_at')->nullable(); // tenders and EOI: offers sealed until then
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_offer_settings');
        Schema::dropIfExists('offer_versions');
        Schema::dropIfExists('offers');
    }
};
