<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 3.2: resized copies, photo checks, and document visibility. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_media', function (Blueprint $table) {
            $table->json('variant_paths')->nullable();
            $table->json('checks')->nullable();
            // Documents: private (approver only) or on_request (buyers can ask for it).
            $table->string('visibility', 12)->nullable();
            $table->string('doc_kind', 20)->nullable();
            $table->string('original_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('listing_media', function (Blueprint $table) {
            $table->dropColumn(['variant_paths', 'checks', 'visibility', 'doc_kind', 'original_name']);
        });
    }
};
