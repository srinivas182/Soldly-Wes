<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('street_address')->nullable();
            $table->foreignId('suburb_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_head_office')->default(false);
            $table->timestamps();

            $table->index(['agency_id', 'is_head_office']);
        });

        Schema::create('agent_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_id')->nullable()->constrained()->nullOnDelete();
            $table->string('slug');
            $table->string('title')->nullable();
            $table->text('bio')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('licence_number', 64)->nullable();
            $table->string('licence_state', 3)->nullable();
            $table->date('licence_expires_at')->nullable();
            $table->string('rea_agent_id', 64)->nullable();
            $table->string('domain_agent_id', 64)->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'user_id']);
            $table->unique(['agency_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_profiles');
        Schema::dropIfExists('offices');
    }
};
