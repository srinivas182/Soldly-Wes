<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 7.2: the offers room. Every answer to an offer is kept (accept, counter, decline, defer),
 * best-and-final rounds have a deadline, and agency listings can give the vendor a secure link.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offer_version_id')->nullable()->constrained()->nullOnDelete();
            // accept, decline, counter, defer, undefer, fell_through, confirm_final
            $table->string('action', 14);
            $table->string('role', 8); // seller, agent, vendor, buyer
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('offer_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->timestamp('deadline');
            $table->boolean('sealed')->default(true);
            $table->text('message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('offers', function (Blueprint $table) {
            $table->foreignId('offer_round_id')->nullable()->after('decided_at')->constrained()->nullOnDelete();
            $table->timestamp('final_confirmed_at')->nullable()->after('offer_round_id');
        });

        Schema::table('listing_offer_settings', function (Blueprint $table) {
            $table->foreignId('vendor_contact_id')->nullable()->after('vendor_mode')->constrained('contacts')->nullOnDelete();
            $table->string('vendor_token', 40)->nullable()->unique()->after('vendor_contact_id');
            $table->unsignedBigInteger('price_update_cents')->nullable()->after('closes_at'); // Victoria: a rejected written offer above the advertised price
            $table->timestamp('price_update_due_at')->nullable()->after('price_update_cents');
        });
    }

    public function down(): void
    {
        Schema::table('listing_offer_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vendor_contact_id');
            $table->dropColumn(['vendor_token', 'price_update_cents', 'price_update_due_at']);
        });
        Schema::table('offers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('offer_round_id');
            $table->dropColumn('final_confirmed_at');
        });
        Schema::dropIfExists('offer_rounds');
        Schema::dropIfExists('offer_responses');
    }
};
