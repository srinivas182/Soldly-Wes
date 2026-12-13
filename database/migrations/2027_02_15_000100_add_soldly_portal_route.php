<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 31.1: agencies can list on realestate.com.au and Domain through Soldly's accounts, with a
 * launch fee charged once per listing when it first goes live there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_portal_states', function (Blueprint $table) {
            $table->string('via', 10)->nullable()->after('status'); // 'soldly' when sent under Soldly's account
            $table->json('moved_from')->nullable(); // {agency_id, external_id}: the old ad to take down once the new one is live
        });

        Schema::create('portal_launches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('portal_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 10); // free, due, charged
            $table->unsignedInteger('amount_cents')->default(0);
            $table->string('period', 7);
            $table->string('stripe_invoice_item', 64)->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'period']);
        });

        Schema::table('agency_plans', function (Blueprint $table) {
            $table->unsignedSmallInteger('free_launches')->default(0); // free launches through Soldly each month
        });
    }

    public function down(): void
    {
        Schema::table('agency_plans', fn (Blueprint $table) => $table->dropColumn('free_launches'));
        Schema::dropIfExists('portal_launches');
        Schema::table('listing_portal_states', fn (Blueprint $table) => $table->dropColumn(['via', 'moved_from']));
    }
};
