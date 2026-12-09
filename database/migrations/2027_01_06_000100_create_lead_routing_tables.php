<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 11.1: agents' territories and availability, routing rules, lead assignments, and seller prospects. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_id')->nullable()->constrained()->nullOnDelete();
            $table->json('property_types')->nullable();
            $table->boolean('working')->default(true);
            $table->timestamp('away_until')->nullable();
            $table->foreignId('cover_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('lead_cap')->nullable();
            $table->timestamp('last_assigned_at')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'user_id']);
        });
        Schema::create('agent_territories', function (Blueprint $table) {
            $table->foreignId('agent_setting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('suburb_id')->constrained()->cascadeOnDelete();
            $table->primary(['agent_setting_id', 'suburb_id']);
        });
        Schema::create('lead_routing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('priority')->default(10);
            $table->string('name', 80);
            $table->json('sources')->nullable();
            $table->json('suburb_ids')->nullable();
            $table->json('property_types')->nullable();
            $table->unsignedBigInteger('min_price')->nullable();
            $table->unsignedBigInteger('max_price')->nullable();
            $table->json('user_ids'); // one person, or a pool taken in turn
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['agency_id', 'priority']);
        });
        Schema::create('pipeline_deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('email', 190)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('address', 200);
            $table->foreignId('suburb_id')->nullable()->constrained()->nullOnDelete();
            $table->string('property_type', 30)->nullable();
            $table->string('source', 30); // appraisal_request, full_service, manual, referral, portal
            $table->string('stage', 20)->default('new');
            $table->unsignedBigInteger('expected_price')->nullable();
            $table->decimal('commission_percent', 5, 2)->nullable();
            $table->string('next_action', 200)->nullable();
            $table->timestamp('next_action_at')->nullable();
            $table->string('lost_reason', 200)->nullable();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('price_estimate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('full_service_move_id')->nullable()->constrained()->nullOnDelete();
            $table->text('message')->nullable();
            $table->timestamp('first_contacted_at')->nullable();
            $table->timestamp('stage_changed_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'stage']);
            $table->index(['agent_id', 'stage']);
        });
        Schema::create('lead_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('lead_type', 20); // conversation, deal
            $table->unsignedBigInteger('lead_id');
            $table->string('source', 30);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('rule', 80);
            $table->string('reason', 300);
            $table->timestamp('assigned_at');
            $table->timestamp('due_at');
            $table->timestamp('first_reply_at')->nullable();
            $table->timestamp('moved_at')->nullable();
            $table->foreignId('moved_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('move_reason', 200)->nullable();
            $table->timestamps();
            $table->index(['lead_type', 'lead_id']);
            $table->index(['agency_id', 'assigned_at']);
            $table->index(['due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_assignments');
        Schema::dropIfExists('pipeline_deals');
        Schema::dropIfExists('lead_routing_rules');
        Schema::dropIfExists('agent_territories');
        Schema::dropIfExists('agent_settings');
    }
};
