<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 33.5: newsletters and monthly market updates, with an engagement score on contacts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletter_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('market_update')->default(true);
            $table->unsignedTinyInteger('day_of_month')->default(5);
            $table->text('intro')->nullable();
            $table->json('sections')->nullable();
            $table->timestamp('approved_at')->nullable(); // the monthly update waits for a principal to approve the template once
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('newsletters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // sent from this agent
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 16); // market_update, one_off
            $table->string('period', 7)->nullable(); // 2027-03 for a market update
            $table->string('subject', 150);
            $table->json('blocks');
            $table->json('audience')->nullable();
            $table->string('status', 10)->default('draft'); // draft, scheduled, sending, sent, cancelled
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->json('metrics')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'user_id', 'kind', 'period']);
            $table->index(['status', 'scheduled_at']);
        });
        Schema::create('newsletter_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('newsletter_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('token', 40)->unique();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamp('bounced_at')->nullable();
            $table->timestamp('complained_at')->nullable();
            $table->timestamps();
            $table->unique(['newsletter_id', 'contact_id']);
        });
        Schema::table('contacts', function (Blueprint $table) {
            $table->unsignedSmallInteger('engagement_score')->default(0);
            $table->timestamp('engaged_at')->nullable();
            $table->timestamp('hot_alerted_at')->nullable();
        });
        Schema::create('contact_engagements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16); // open, click, listing_view, site_visit
            $table->unsignedTinyInteger('points');
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at');
            $table->index(['contact_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_engagements');
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn(['engagement_score', 'engaged_at', 'hot_alerted_at']));
        Schema::dropIfExists('newsletter_recipients');
        Schema::dropIfExists('newsletters');
        Schema::dropIfExists('newsletter_settings');
    }
};
