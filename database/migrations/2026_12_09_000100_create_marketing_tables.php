<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1.1: agency plans and seller packages shown on the public sites, editable platform
 * settings and enquiries from agencies and the public.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 60);
            $table->string('summary', 200);
            /** Prices in cents, GST inclusive. */
            $table->unsignedInteger('monthly_price_cents');
            $table->unsignedInteger('yearly_price_cents');
            $table->unsignedSmallInteger('trial_days')->default(14);
            /** Empty means unlimited. */
            $table->unsignedSmallInteger('max_offices')->nullable();
            $table->unsignedSmallInteger('max_members')->nullable();
            $table->json('features');
            $table->boolean('highlighted')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('seller_packages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 60);
            $table->string('summary', 200);
            /** Price in cents, GST inclusive. */
            $table->unsignedInteger('price_cents');
            $table->string('billing_note', 60)->default('Until sold');
            $table->json('features');
            $table->boolean('highlighted')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->json('value');
            $table->timestamps();
        });

        Schema::create('partner_enquiries', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->index();
            $table->string('status', 20)->default('new')->index();
            $table->string('name', 120);
            $table->string('email', 190);
            $table->string('phone', 30)->nullable();
            $table->string('agency_name', 160)->nullable();
            $table->unsignedSmallInteger('offices')->nullable();
            $table->string('state', 3)->nullable();
            $table->text('message')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_enquiries');
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('seller_packages');
        Schema::dropIfExists('agency_plans');
    }
};
