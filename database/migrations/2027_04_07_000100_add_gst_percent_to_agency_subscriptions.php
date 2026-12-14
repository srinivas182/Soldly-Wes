<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The GST rate a subscription's Stripe prices add (Sprint 38.4). Null: it is still on the prices
 * from before plan prices became "+ GST", until HQ moves it at its next billing date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agency_subscriptions', function (Blueprint $table): void {
            $table->decimal('gst_percent', 5, 2)->nullable();
            $table->timestamp('gst_moved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agency_subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['gst_percent', 'gst_moved_at']);
        });
    }
};
