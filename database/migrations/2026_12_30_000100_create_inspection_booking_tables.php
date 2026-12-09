<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 6.3: booking, check-in, follow-up and feedback for open homes and private inspections. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->boolean('registration_required')->default(false);
            $table->unsignedSmallInteger('running_late_minutes')->nullable();
            $table->timestamp('followed_up_at')->nullable();
            $table->string('safety_token', 40)->nullable()->unique(); // "share my inspection" link for private sellers
        });

        Schema::table('listings', function (Blueprint $table) {
            $table->string('checkin_token', 24)->nullable()->unique(); // one QR per listing, matched to the open home by time
        });

        Schema::create('inspection_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('booked'); // booked, attended, no_show, cancelled
            $table->string('source', 12)->default('web'); // web, inbox, assistant, request
            $table->unsignedTinyInteger('people')->default(1);
            $table->string('token', 40)->unique(); // calendar file and cancel link
            $table->timestamp('reminded_day_at')->nullable();
            $table->timestamp('reminded_soon_at')->nullable();
            $table->timestamps();
            $table->unique(['inspection_id', 'contact_id']);
        });

        Schema::create('inspection_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->text('preferred_times');
            $table->string('status', 12)->default('requested'); // requested, booked, declined
            $table->foreignId('inspection_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('mobile_verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('inspection_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inspection_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('inspection_bookings')->nullOnDelete();
            $table->string('method', 8); // qr, kiosk, host
            $table->boolean('share_with_seller')->default(true);
            $table->string('interest', 6)->nullable(); // hot, warm, cold
            $table->text('notes')->nullable();
            $table->string('feedback_token', 40)->unique();
            $table->json('feedback')->nullable();
            $table->timestamp('feedback_at')->nullable();
            $table->timestamp('followed_up_at')->nullable();
            $table->timestamp('checked_in_at');
            $table->timestamps();
            $table->index(['listing_id', 'contact_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_attendances');
        Schema::dropIfExists('inspection_requests');
        Schema::dropIfExists('inspection_bookings');
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn('checkin_token'));
        Schema::table('inspections', fn (Blueprint $table) => $table->dropColumn(['registration_required', 'running_late_minutes', 'followed_up_at', 'safety_token']));
    }
};
