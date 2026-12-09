<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 5.2b: socialrealestate.ai accounts, inbound events and listing statistics. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sre_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete(); // private sellers
            $table->string('account_id', 80)->unique();
            $table->string('account_name', 160)->nullable();
            $table->string('plan_code', 60)->nullable();
            $table->string('plan_name', 80)->nullable();
            $table->boolean('paid')->default(false);
            $table->string('plan_status', 16)->default('active'); // active, past_due, cancelled
            $table->date('renews_at')->nullable();
            $table->json('listing_quota')->nullable();
            $table->timestamp('lapsed_at')->nullable();
            $table->string('discount_coupon', 60)->nullable(); // Stripe coupon on the agency subscription
            $table->timestamp('checked_at')->nullable();
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('partner_inbound_events', function (Blueprint $table) {
            $table->id();
            $table->string('partner', 20);
            $table->string('event_id', 80);
            $table->string('type', 40);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['partner', 'event_id']);
        });

        Schema::create('listing_portal_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('portal_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('saves')->default(0);
            $table->unsignedInteger('shares')->default(0);
            $table->unsignedInteger('video_plays')->default(0);
            $table->unique(['listing_id', 'portal_id', 'date']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('member_discount_cents')->default(0)->after('discount_cents');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('member_discount_cents'));
        Schema::dropIfExists('listing_portal_stats');
        Schema::dropIfExists('partner_inbound_events');
        Schema::dropIfExists('sre_memberships');
    }
};
