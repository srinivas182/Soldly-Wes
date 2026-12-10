<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 18.5: overseas portals, other currencies and languages, and the United States. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currency_rates', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('currency', 3);
            $table->decimal('rate', 14, 6); // units of the currency for one Australian dollar
            $table->timestamps();
            $table->unique(['date', 'currency']);
        });
        Schema::create('listing_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 8);
            $table->string('headline', 200)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 10)->default('draft'); // draft, approved
            $table->boolean('machine')->default(true); // translated by AI, then checked by a person
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['listing_id', 'locale']);
        });
        Schema::table('listings', function (Blueprint $table) {
            $table->string('country', 2)->default('AU');
            $table->string('currency', 3)->default('AUD');
            $table->boolean('new_dwelling')->default(false); // never lived in: foreign buyers can buy it
        });
        Schema::table('networks', function (Blueprint $table) {
            $table->json('countries')->nullable(); // AU, US
        });
        Schema::table('scheduled_feeds', fn (Blueprint $table) => $table->string('format', 24)->change()); // rightmove_overseas and others
        // US states are stored as US-TX and so on.
        Schema::table('network_members', fn (Blueprint $table) => $table->string('state', 6)->change());
        Schema::table('network_licensees', fn (Blueprint $table) => $table->string('state', 6)->change());
        Schema::table('projects', function (Blueprint $table) {
            $table->string('postcode', 10)->nullable()->change(); // US ZIP codes
            $table->string('country', 2)->default('AU');
            $table->string('currency', 3)->default('AUD');
        });
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['country', 'currency']));
        Schema::table('networks', fn (Blueprint $table) => $table->dropColumn('countries'));
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn(['country', 'currency', 'new_dwelling']));
        Schema::dropIfExists('listing_translations');
        Schema::dropIfExists('currency_rates');
    }
};
