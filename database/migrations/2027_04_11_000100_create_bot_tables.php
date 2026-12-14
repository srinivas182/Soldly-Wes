<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ask Soldly (Sprint 39.2 and 39.3): website bot conversations on soldsolo.com.au and on agency
 * and agent sites, and demos booked in Soldly's own calendar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_conversations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('site', 12); // main, agency
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('agent_user_id')->nullable()->constrained('users')->nullOnDelete(); // an agent's own site
            $table->string('bot_name', 40);
            $table->json('messages'); // [{role: visitor|bot|person, text, at}]
            $table->string('name', 120)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('phone', 40)->nullable();
            $table->timestamp('consent_at')->nullable(); // agreed to us keeping their details
            $table->string('status', 16)->default('open'); // open, handed_over, closed
            $table->string('outcome', 24)->nullable(); // demo_booked, booked, handed_over, details_left
            $table->boolean('credit_spent')->default(false);
            $table->json('meta')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['site', 'agency_id', 'created_at']);
        });

        Schema::create('demo_bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bot_conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('partner_enquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('email', 190);
            $table->string('phone', 40)->nullable();
            $table->string('agency_name', 160)->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 12)->default('booked'); // booked, cancelled
            $table->string('token', 40)->unique();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('starts_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_bookings');
        Schema::dropIfExists('bot_conversations');
    }
};
