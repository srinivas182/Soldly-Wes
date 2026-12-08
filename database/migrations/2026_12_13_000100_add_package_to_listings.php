<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 2.4: the seller package a listing is on, set when the seller pays. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->foreignId('seller_package_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('package_paid_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('seller_package_id');
            $table->dropColumn('package_paid_at');
        });
    }
};
