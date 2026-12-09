<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 9.1: buyer accounts. Sign-in emails carry a six-digit code as well as the link, a buyer's
 * ready-to-buy profile, and the history a buyer has claimed (contacts, disclosure links and signing
 * requests that match their verified email or mobile).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('login_tokens', function (Blueprint $table) {
            /** sha256 of the six-digit code sent with an emailed sign-in link. */
            $table->char('code_hash', 64)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
        });

        Schema::create('buyer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('mobile', 20)->nullable();
            $table->timestamp('mobile_verified_at')->nullable();
            $table->string('conveyancer_name', 190)->nullable();
            $table->string('conveyancer_email', 190)->nullable();
            /** "Let sellers and agents send me matching homes": off by default. */
            $table->boolean('open_to_contact')->default(false);
            $table->timestamp('emails_stopped_at')->nullable();
            $table->timestamps();
        });

        Schema::create('buyer_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('linkable_type', 30); // contact, disclosure_link, envelope_signer
            $table->unsignedBigInteger('linkable_id');
            $table->string('matched_by', 10); // email, mobile
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'linkable_type', 'linkable_id']);
            $table->index(['linkable_type', 'linkable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buyer_links');
        Schema::dropIfExists('buyer_profiles');
        Schema::table('login_tokens', fn (Blueprint $table) => $table->dropColumn(['code_hash', 'attempts']));
    }
};
