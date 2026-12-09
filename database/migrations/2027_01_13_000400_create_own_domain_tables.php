<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 12.4: agencies' own domains for their storefront, and their own domain for sending
 * email. storefronts.domain keeps the canonical host while the domain is working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('storefront_id')->constrained()->cascadeOnDelete();
            $table->string('host', 190)->unique(); // harbourrealty.com.au or www.harbourrealty.com.au
            $table->string('kind', 8); // bare, www
            $table->string('token', 48); // TXT ownership token, the same for both rows
            $table->string('status', 12)->default('waiting'); // waiting, active, failing
            $table->boolean('dns_ok')->default(false);
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_error', 400)->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('failing_since')->nullable();
            $table->timestamps();
            $table->index(['storefront_id', 'status']);
        });

        Schema::create('email_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('domain', 190);
            $table->string('local_part', 64)->default('hello');
            $table->json('dkim_tokens')->nullable();
            $table->string('status', 12)->default('pending'); // pending, verified, failing
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_error', 400)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_domains');
        Schema::dropIfExists('storefront_domains');
    }
};
