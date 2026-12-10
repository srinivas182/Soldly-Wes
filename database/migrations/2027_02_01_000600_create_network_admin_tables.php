<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 18.6: running the network: recruiting, onboarding, compliance and moving agents' work on. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('network_prospects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('email', 190)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('state', 6)->nullable();
            $table->string('current_agency', 160)->nullable();
            $table->string('source', 12)->default('other'); // referral, website, event, import, other
            $table->foreignId('sponsor_member_id')->nullable()->constrained('network_members')->nullOnDelete();
            $table->string('stage', 10)->default('lead'); // lead, talking, invited, applied, joined, lost
            $table->text('notes')->nullable();
            $table->timestamp('next_action_at')->nullable();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('invited_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'stage']);
            $table->index(['agency_id', 'email']);
        });
        Schema::table('network_members', function (Blueprint $table) {
            $table->timestamp('training_completed_at')->nullable();
            $table->unsignedSmallInteger('cpd_year')->nullable(); // financial year starting
            $table->decimal('cpd_points', 5, 1)->nullable();
            $table->unsignedSmallInteger('pi_reminded_days')->nullable();
        });
        Schema::table('listing_import_items', function (Blueprint $table) {
            $table->string('agent_key', 190)->nullable(); // the agent in the old system, so listings follow them when they join
        });
    }

    public function down(): void
    {
        Schema::table('listing_import_items', fn (Blueprint $table) => $table->dropColumn('agent_key'));
        Schema::table('network_members', fn (Blueprint $table) => $table->dropColumn(['training_completed_at', 'cpd_year', 'cpd_points', 'pi_reminded_days']));
        Schema::dropIfExists('network_prospects');
    }
};
