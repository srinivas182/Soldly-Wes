<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 12.5: just-listed and just-sold campaigns — social accounts, the agency's settings for
 * each moment, campaigns and their items per channel, email recipients with opens, clicks and
 * unsubscribes, letterbox partners and orders, and lead attribution.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // an agent's own page
            $table->string('provider', 12); // facebook, instagram, linkedin
            $table->string('external_id', 64);
            $table->string('name', 160);
            $table->text('token'); // encrypted
            $table->timestamp('expires_at')->nullable();
            $table->boolean('enabled')->default(true);
            $table->string('status', 12)->default('active'); // active, error
            $table->string('last_error', 300)->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'provider', 'external_id']);
        });

        Schema::create('campaign_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('moment', 16);
            $table->string('approval', 10)->default('agent'); // agent, automatic, off
            $table->json('channels');
            $table->json('audience');
            $table->unsignedTinyInteger('send_hour')->default(10);
            $table->timestamps();
            $table->unique(['agency_id', 'moment']);
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('moment', 16);
            $table->string('status', 12)->default('waiting'); // waiting, scheduled, sending, sent, cancelled
            $table->string('token', 32)->unique(); // campaign links: ?c=
            $table->text('caption')->nullable();
            $table->string('email_subject', 160)->nullable();
            $table->text('email_intro')->nullable();
            $table->text('sms_text')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('visits')->default(0);
            $table->timestamps();
            $table->index(['agency_id', 'status']);
            $table->index(['listing_id', 'moment']);
        });

        Schema::create('campaign_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 12); // facebook, instagram, linkedin, email, sms
            $table->foreignId('social_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('pending'); // pending, sent, failed, skipped
            $table->string('external_id', 120)->nullable();
            $table->string('image_token', 40)->nullable()->unique();
            $table->string('image_path')->nullable();
            $table->json('metrics')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('metrics_at')->nullable();
            $table->timestamps();
        });

        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('token', 40)->unique();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();
            $table->unique(['campaign_item_id', 'contact_id']);
        });

        Schema::create('letterbox_partners', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 190);
            $table->json('states');
            $table->unsignedInteger('postcard_cents_per_100');
            $table->unsignedInteger('dl_cents_per_100');
            $table->unsignedInteger('minimum')->default(500);
            $table->unsignedTinyInteger('turnaround_days')->default(5);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('letterbox_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('letterbox_partner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('piece', 10); // postcard, dl_flyer
            $table->string('moment', 16);
            $table->unsignedInteger('quantity');
            $table->string('area', 500);
            $table->unsignedInteger('price_cents');
            $table->unsignedInteger('fee_cents');
            $table->string('status', 12)->default('pending'); // pending, paid, printing, delivered, cancelled
            $table->string('partner_token', 40)->unique();
            $table->string('stripe_session_id', 120)->nullable()->unique();
            $table->json('proof')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });

        Schema::table('pipeline_deals', function (Blueprint $table) {
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('listings', function (Blueprint $table) {
            // The vendor agreed that just-sold marketing may show the address and disclosed price.
            $table->boolean('just_sold_consent')->nullable();
        });
        Schema::table('listing_authorities', function (Blueprint $table) {
            $table->boolean('just_sold_consent')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('listing_authorities', fn (Blueprint $table) => $table->dropColumn('just_sold_consent'));
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn('just_sold_consent'));
        Schema::table('pipeline_deals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('campaign_id');
        });
        foreach (['letterbox_orders', 'letterbox_partners', 'campaign_recipients', 'campaign_items', 'campaigns', 'campaign_settings', 'social_accounts'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
