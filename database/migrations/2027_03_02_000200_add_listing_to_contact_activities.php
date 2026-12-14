<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Open-home and enquiry history from an old system, linked to the listing it was about (Sprint 34.3). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_activities', function (Blueprint $table): void {
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['listing_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::table('contact_activities', function (Blueprint $table): void {
            $table->dropIndex(['listing_id', 'kind']);
            $table->dropConstrainedForeignId('listing_id');
        });
    }
};
