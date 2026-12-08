<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('buyer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 24);
            $table->string('status', 16)->default('new');
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->text('message')->nullable();
            $table->string('external_id', 128)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('first_replied_at')->nullable();
            $table->timestamps();

            $table->index(['agency_id', 'status', 'received_at']);
            $table->index(['listing_id', 'received_at']);
            $table->index(['assigned_to', 'status']);
            $table->unique(['source', 'external_id']);
        });

        Schema::create('portals', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique();
            $table->string('name');
            $table->string('method', 16);
            $table->string('website')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('agency_portal_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('portal_id')->constrained()->cascadeOnDelete();
            $table->text('credentials')->nullable();
            $table->string('portal_agency_id', 64)->nullable();
            $table->string('status', 16)->default('pending');
            $table->text('last_error')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'portal_id']);
        });

        Schema::create('listing_portal_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('portal_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('not_selected');
            $table->string('portal_listing_id', 64)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('last_live_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();

            $table->unique(['listing_id', 'portal_id']);
            $table->index(['portal_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_portal_states');
        Schema::dropIfExists('agency_portal_accounts');
        Schema::dropIfExists('portals');
        Schema::dropIfExists('enquiries');
    }
};
