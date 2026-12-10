<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 18.2: a personal website for every network agent, under the network's brand. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 80);
            $table->boolean('published')->default(true);
            $table->string('headline', 120)->nullable();
            $table->text('bio')->nullable();
            $table->json('areas')->nullable(); // suburbs they work in
            $table->json('languages')->nullable();
            $table->string('accent_color', 7)->nullable(); // within the network's brand
            $table->string('hero_path', 255)->nullable();
            $table->string('domain', 190)->nullable()->unique(); // their own domain, once it works
            $table->string('pending_domain', 190)->nullable()->unique();
            $table->string('domain_token', 48)->nullable();
            $table->string('domain_status', 12)->nullable(); // waiting, active, failing
            $table->timestamp('domain_checked_at')->nullable();
            $table->string('domain_error', 400)->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'slug']);
            $table->unique(['agency_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_sites');
    }
};
