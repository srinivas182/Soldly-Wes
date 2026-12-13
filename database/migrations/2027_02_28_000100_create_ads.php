<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 33.8: paid ads for listings and agents on Meta (Facebook, Instagram) and Google. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // the agent it promotes or who made it
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->string('goal', 12); // buyers, appraisals
            $table->string('token', 32)->unique(); // tracked landing link and image addresses
            $table->json('platforms');
            $table->unsignedInteger('budget_cents');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 10)->default('draft'); // draft, waiting, live, paused, ended, rejected, failed
            $table->boolean('test_mode')->default(true);
            $table->string('account', 6)->default('soldly'); // soldly, own
            $table->json('creative');
            $table->json('audience');
            $table->json('external')->nullable();
            $table->decimal('margin_percent', 5, 2)->default(0);
            $table->json('results')->nullable(); // platform figures: reach, impressions, clicks, spend_cents
            $table->unsignedInteger('landed')->default(0); // people who reached the site from the ad
            $table->unsignedInteger('enquiries')->default(0);
            $table->unsignedInteger('bookings')->default(0);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'status']);
        });
        Schema::create('ad_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 8); // meta, google
            $table->string('account_id', 40);
            $table->text('credentials'); // encrypted
            $table->string('status', 10)->default('active');
            $table->timestamps();
            $table->unique(['agency_id', 'platform']);
        });
        Schema::create('ad_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7);
            $table->unsignedInteger('spend_cents');
            $table->unsignedInteger('margin_cents');
            $table->string('stripe_invoice_item', 64)->nullable();
            $table->timestamps();
            $table->unique(['ad_campaign_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_charges');
        Schema::dropIfExists('ad_accounts');
        Schema::dropIfExists('ad_campaigns');
    }
};
