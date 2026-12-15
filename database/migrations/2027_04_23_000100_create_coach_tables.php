<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 42.6: the daily coach (tip of the day, morning phone tip, evening cheer). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table): void {
            $table->boolean('coach_on')->default(true); // the agency's switch for its team
        });

        Schema::create('coach_prefs', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('show', 6)->default('modal'); // modal, card or off (the back-office tip)
            $table->boolean('push_morning')->default(true);
            $table->boolean('push_evening')->default(true);
            $table->string('morning_at', 5)->default('07:30');
            $table->string('evening_at', 5)->default('18:30');
            $table->boolean('weekends')->default(false);
            $table->string('timezone', 40)->default('Australia/Sydney');
            $table->timestamps();
        });

        Schema::create('coach_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->date('day'); // in the person's time zone
            $table->string('kind', 8); // tip or cheer
            $table->text('text');
            $table->string('source', 8)->default('library'); // ai or library
            $table->timestamp('seen_at')->nullable();
            $table->timestamp('pushed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'day', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_messages');
        Schema::dropIfExists('coach_prefs');
        Schema::table('agencies', function (Blueprint $table): void {
            $table->dropColumn('coach_on');
        });
    }
};
