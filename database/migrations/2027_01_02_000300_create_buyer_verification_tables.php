<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 7.3: buyers prove who they are (through their bank with ConnectID, or a document check)
 * and can show a lender's pre-approval or proof of funds. Only results are kept: never ID numbers
 * or images. Buyers are recognised across listings by a keyed hash of their mobile and email.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buyer_verifications', function (Blueprint $table) {
            $table->id();
            $table->string('mobile_hash', 64)->nullable()->index();
            $table->string('email_hash', 64)->nullable()->index();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 10); // connectid, document
            $table->string('status', 10); // verified, failed
            $table->string('given_name', 120)->nullable();
            $table->string('family_name', 120)->nullable();
            $table->unsignedSmallInteger('birth_year')->nullable();
            $table->string('provider', 120)->nullable(); // the bank, or the document provider
            $table->string('provider_ref', 190)->nullable();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete(); // whose allowance the check used
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_proofs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->string('mobile_hash', 64)->nullable()->index();
            $table->string('email_hash', 64)->nullable()->index();
            $table->string('kind', 12); // preapproval, funds
            $table->string('status', 12)->default('reading'); // reading, read, unreadable
            $table->string('lender', 120)->nullable();
            $table->unsignedBigInteger('amount_cents')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('name_on_letter', 190)->nullable();
            $table->boolean('name_matches')->nullable();
            $table->boolean('share_amount')->default(false);
            $table->string('path', 255)->nullable();
            $table->string('mime', 60)->nullable();
            $table->timestamp('file_deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::table('offers', function (Blueprint $table) {
            $table->timestamp('held_for_id_at')->nullable()->after('final_confirmed_at');
        });
        Schema::table('listing_offer_settings', function (Blueprint $table) {
            $table->boolean('require_id_to_offer')->default(false)->after('require_id');
        });
        Schema::table('agencies', function (Blueprint $table) {
            $table->string('offer_require_id', 8)->nullable(); // accept, offer
        });
    }

    public function down(): void
    {
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn('offer_require_id'));
        Schema::table('listing_offer_settings', fn (Blueprint $table) => $table->dropColumn('require_id_to_offer'));
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn('held_for_id_at'));
        Schema::dropIfExists('finance_proofs');
        Schema::dropIfExists('buyer_verifications');
    }
};
