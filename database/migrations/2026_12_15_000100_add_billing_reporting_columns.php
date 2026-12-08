<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 2.6: when a subscription ended (for churn) and each storefront's refund policy. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agency_subscriptions', function (Blueprint $table) {
            $table->timestamp('ended_at')->nullable()->index();
            $table->timestamp('converted_at')->nullable();
        });

        Schema::table('storefronts', function (Blueprint $table) {
            // until_approved: full refund until the listing is approved, none after (the default).
            $table->string('refund_policy', 20)->default('until_approved');
        });
    }

    public function down(): void
    {
        Schema::table('storefronts', function (Blueprint $table) {
            $table->dropColumn('refund_policy');
        });
        Schema::table('agency_subscriptions', function (Blueprint $table) {
            $table->dropColumn(['ended_at', 'converted_at']);
        });
    }
};
