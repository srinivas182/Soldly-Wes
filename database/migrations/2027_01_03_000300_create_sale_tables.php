<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 8.3: a sale starts when an offer is accepted. Conveyancers for either side work on it
 * through a private link (confirmed with an emailed code), see the sale advice and documents,
 * upload to the vault, update milestones and message the seller or agent. The seller's
 * conveyancer can be invited before listing, to prepare the contract and disclosure.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('offer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('offer_version_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('buyer_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->string('state', 3);
            $table->unsignedBigInteger('price_cents');
            $table->string('status', 20)->default('open'); // open, unconditional, settled, fell_through
            $table->timestamp('contract_signed_at')->nullable();
            $table->timestamp('exchanged_at')->nullable();
            $table->timestamp('cooling_off_ends_at')->nullable();
            $table->timestamp('unconditional_at')->nullable();
            $table->date('settlement_due_on')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('fell_through_at')->nullable();
            $table->boolean('show_price')->default(false);
            $table->timestamps();
            $table->index(['listing_id', 'status']);
        });

        Schema::create('sale_parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->string('side', 10); // seller, buyer
            $table->string('name', 190);
            $table->string('firm', 190)->nullable();
            $table->string('email', 190);
            $table->string('mobile', 20)->nullable();
            $table->string('licence', 60)->nullable();
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('email_confirmed_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->text('request_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['listing_id', 'side']);
        });

        Schema::create('sale_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->timestamp('due_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->string('done_by', 190)->nullable();
            $table->string('done_role', 20)->nullable();
            $table->string('source', 20)->default('worked_out'); // worked_out, conveyancer, agent, seller
            $table->string('note', 500)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->unique(['sale_id', 'key']);
        });

        Schema::create('sale_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_party_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_role', 20); // seller, agent, conveyancer
            $table->string('author_name', 190);
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('directory_conveyancers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 190);
            $table->string('firm', 190);
            $table->json('states');
            $table->string('email', 190);
            $table->string('phone', 30)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('referral_note', 500)->nullable(); // any fee SoldSolo receives, shown to sellers
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('directory_conveyancers');
        Schema::dropIfExists('sale_messages');
        Schema::dropIfExists('sale_milestones');
        Schema::dropIfExists('sale_parties');
        Schema::dropIfExists('sales');
    }
};
