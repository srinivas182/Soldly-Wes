<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 10.1: agencies in the Get Help marketplace. Their fixed-price tasks, the suburbs they
 * cover and when, which of their agents do the work, and the marketplace terms.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_marketplace', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('base_suburb_id')->nullable()->constrained('suburbs')->nullOnDelete();
            $table->unsignedSmallInteger('radius_km')->nullable();
            /** Weekly hours: {"mon": ["08:00","18:00"], "sun": null, ...} */
            $table->json('availability')->nullable();
            $table->json('blocked_dates')->nullable();
            $table->boolean('active')->default(false);
            $table->timestamp('terms_accepted_at')->nullable();
            $table->foreignId('terms_accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('full_service_terms', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('agency_marketplace_suburb', function (Blueprint $table) {
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('suburb_id')->constrained()->cascadeOnDelete();
            $table->primary(['agency_id', 'suburb_id']);
            $table->index('suburb_id');
        });

        Schema::create('agency_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('task_type', 30);
            $table->unsignedInteger('price_cents'); // including GST
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->string('includes', 500)->nullable();
            $table->json('extras')->nullable(); // [{"label": "Extra hour", "price_cents": 8000}]
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['agency_id', 'task_type']);
        });

        Schema::table('agent_profiles', function (Blueprint $table) {
            $table->boolean('marketplace')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('agent_profiles', fn (Blueprint $table) => $table->dropColumn('marketplace'));
        Schema::dropIfExists('agency_services');
        Schema::dropIfExists('agency_marketplace_suburb');
        Schema::dropIfExists('agency_marketplace');
    }
};
