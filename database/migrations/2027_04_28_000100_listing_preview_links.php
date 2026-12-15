<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 44.3: private preview links (7 days, not indexed); vendors may approve agency listings from them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_preview_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('can_approve')->default(false);
            $table->timestamp('expires_at');
            $table->timestamp('approved_at')->nullable();
            $table->string('approved_name', 120)->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_preview_links');
    }
};
