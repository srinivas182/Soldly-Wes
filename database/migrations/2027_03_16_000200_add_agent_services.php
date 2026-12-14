<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An agent's services and fees, shown to sellers who verify their mobile (Sprint 35.6). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_profiles', function (Blueprint $table): void {
            $table->json('services')->nullable();               // [{name, price, includes[]}]
            $table->string('services_note', 500)->nullable();   // e.g. "Fees include GST. Marketing paid upfront."
            $table->timestamp('services_updated_at')->nullable();
        });
        Schema::table('pipeline_deals', function (Blueprint $table): void {
            $table->timestamp('phone_verified_at')->nullable(); // the seller confirmed a code sent to this mobile
        });
    }

    public function down(): void
    {
        Schema::table('pipeline_deals', function (Blueprint $table): void {
            $table->dropColumn('phone_verified_at');
        });
        Schema::table('agent_profiles', function (Blueprint $table): void {
            $table->dropColumn(['services', 'services_note', 'services_updated_at']);
        });
    }
};
