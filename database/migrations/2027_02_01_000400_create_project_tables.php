<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 18.4: shared project stock. Off-the-plan and new developments any network agent can sell. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete(); // the network
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->string('developer_name', 120)->nullable();
            $table->string('kind', 16); // apartments, townhouses, house_and_land, land
            $table->string('address', 200)->nullable();
            $table->string('suburb_name', 80);
            $table->string('state', 3);
            $table->string('postcode', 4)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 10)->default('draft'); // draft, selling, closed
            $table->unsignedSmallInteger('hold_hours')->default(48);
            $table->unsignedTinyInteger('max_holds_per_agent')->default(3);
            $table->string('sell_scope', 10)->default('network'); // network, selected
            $table->string('commission_type', 8)->default('percent'); // percent, flat
            $table->decimal('commission_value', 10, 2)->default(0); // percent of the price, or dollars per lot
            $table->unsignedTinyInteger('paid_on_exchange_percent')->default(50); // the rest at settlement
            $table->date('completion_date')->nullable();
            $table->string('hero_path', 255)->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'slug']);
        });
        Schema::create('project_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
        Schema::create('project_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stage_id')->nullable()->constrained('project_stages')->nullOnDelete();
            $table->string('lot_number', 20);
            $table->unsignedTinyInteger('bedrooms')->nullable();
            $table->unsignedTinyInteger('bathrooms')->nullable();
            $table->unsignedTinyInteger('car_spaces')->nullable();
            $table->unsignedSmallInteger('internal_m2')->nullable();
            $table->unsignedSmallInteger('external_m2')->nullable();
            $table->unsignedInteger('land_m2')->nullable();
            $table->string('level', 10)->nullable();
            $table->string('aspect', 20)->nullable();
            $table->unsignedBigInteger('price_cents');
            $table->string('status', 10)->default('available'); // available, held, reserved, exchanged, settled, withdrawn
            $table->foreignId('held_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('held_until')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'lot_number']);
            $table->index(['project_id', 'status']);
            $table->index(['status', 'held_until']);
        });
        Schema::create('project_agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['project_id', 'user_id']);
        });
        Schema::create('project_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained('project_lots')->cascadeOnDelete();
            $table->foreignId('agent_user_id')->constrained('users');
            $table->string('buyer_name', 120);
            $table->string('buyer_email', 190);
            $table->string('buyer_phone', 30)->nullable();
            $table->string('buyer_solicitor', 160)->nullable();
            $table->boolean('foreign_buyer')->default(false);
            $table->string('notes', 1000)->nullable();
            $table->unsignedBigInteger('price_cents');
            $table->unsignedInteger('commission_cents');
            $table->string('status', 10)->default('requested'); // requested, accepted, declined, exchanged, settled, cancelled
            $table->string('decline_reason', 300)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('exchanged_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->foreignId('deal_id')->nullable()->constrained('pipeline_deals')->nullOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'status']);
        });
        Schema::create('project_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('path', 255);
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        // The developer's own login: they see their projects' progress and nothing else.
        Schema::create('project_developers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('email', 190);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'email']);
        });
    }

    public function down(): void
    {
        foreach (['project_developers', 'project_documents', 'project_reservations', 'project_agents', 'project_lots', 'project_stages', 'projects'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
