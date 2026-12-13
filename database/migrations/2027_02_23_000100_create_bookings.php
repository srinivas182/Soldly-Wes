<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 33.3: visitors book a call, a video call or an appraisal straight into an agent's free times. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(true);
            $table->json('kinds'); // call, video, appraisal
            $table->json('hours'); // ISO weekday (1 = Monday) => [["09:00", "17:00"], ...]
            $table->unsignedSmallInteger('buffer_minutes')->default(15);
            $table->unsignedSmallInteger('travel_minutes')->default(30); // before and after an appraisal visit
            $table->unsignedSmallInteger('notice_hours')->default(2);
            $table->unsignedSmallInteger('days_ahead')->default(21);
            $table->string('video_link', 255)->nullable(); // their Zoom, Teams or Meet room
            $table->string('timezone', 40)->default('Australia/Sydney');
            $table->timestamps();
            $table->unique(['agency_id', 'user_id']);
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // the agent
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('pipeline_deal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('appraisal_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10); // call, video, appraisal
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('address', 200)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 12)->default('booked'); // booked, cancelled, completed, no_show
            $table->string('token', 40)->unique();
            $table->string('source', 20)->default('agent_site');
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by', 8)->nullable(); // visitor, agent
            $table->timestamp('reminded_day_at')->nullable();
            $table->timestamp('reminded_soon_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'starts_at']);
            $table->index(['status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('booking_settings');
    }
};
