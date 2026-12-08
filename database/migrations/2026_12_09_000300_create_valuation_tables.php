<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1.3: price estimates, open-data suburb medians, "track my property" and consents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suburb_medians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('suburb_id')->constrained()->cascadeOnDelete();
            $table->string('property_type', 20);
            $table->unsignedBigInteger('median_price');
            $table->unsignedInteger('sales_count')->nullable();
            $table->date('period_end');
            $table->string('source', 160);
            $table->string('source_url', 500)->nullable();
            $table->timestamps();

            $table->unique(['suburb_id', 'property_type', 'period_end']);
        });

        Schema::create('price_estimates', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('storefront_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('suburb_id')->nullable()->constrained()->nullOnDelete();
            /** Hash of the normalised address and attributes, for the 7-day cache. */
            $table->string('cache_key', 64)->index();
            $table->string('address_label', 255);
            $table->string('address_ref', 120)->nullable();
            $table->string('street_address', 190)->nullable();
            $table->string('property_type', 20);
            $table->unsignedTinyInteger('bedrooms')->nullable();
            $table->unsignedTinyInteger('bathrooms')->nullable();
            $table->unsignedTinyInteger('car_spaces')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            /** Empty when no provider could give an estimate. */
            $table->unsignedBigInteger('low')->nullable();
            $table->unsignedBigInteger('mid')->nullable();
            $table->unsignedBigInteger('high')->nullable();
            $table->string('confidence', 10)->nullable();
            /** True when the figure is a suburb median, not an estimate for this property. */
            $table->boolean('is_suburb_median')->default(false);
            $table->string('provider', 40)->nullable();
            $table->string('source_label', 200)->nullable();
            $table->date('source_date')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('property_tracks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('storefront_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('price_estimate_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email', 190);
            $table->string('address_label', 255);
            $table->string('address_ref', 120)->nullable();
            $table->foreignId('suburb_id')->nullable()->constrained()->nullOnDelete();
            $table->string('property_type', 20);
            $table->unsignedTinyInteger('bedrooms')->nullable();
            $table->unsignedTinyInteger('bathrooms')->nullable();
            $table->unsignedTinyInteger('car_spaces')->nullable();
            $table->string('token', 64)->unique();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamp('next_send_at')->nullable()->index();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();

            $table->index(['email', 'address_label']);
        });

        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('email', 190)->nullable()->index();
            /** collection_notice, marketing, property_tracking */
            $table->string('purpose', 40);
            /** Version of the wording shown when the consent was given. */
            $table->string('wording_version', 20);
            $table->text('wording');
            $table->string('source', 60);
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('given_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->index(['purpose', 'withdrawn_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consents');
        Schema::dropIfExists('property_tracks');
        Schema::dropIfExists('price_estimates');
        Schema::dropIfExists('suburb_medians');
    }
};
