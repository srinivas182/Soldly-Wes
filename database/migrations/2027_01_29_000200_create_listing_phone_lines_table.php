<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 16.2: an AI-answered phone line for each listing. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_phone_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // dedicated, shared
            $table->string('number', 20); // E.164
            $table->string('code', 4)->nullable(); // shared number only
            $table->string('twilio_sid', 40)->nullable();
            $table->string('status', 10)->default('active'); // active, off, released
            $table->unsignedInteger('seconds_used')->default(0);
            $table->unsignedInteger('minutes_limit')->default(300);
            $table->boolean('transfer_enabled')->default(false);
            $table->string('transfer_to', 20)->nullable(); // the seller's or agent's mobile, never shown to callers
            $table->json('transfer_hours')->nullable(); // {"from": "09:00", "to": "18:00", "days": [1..7]}
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['number', 'code']);
            $table->index('number');
        });
        Schema::table('seller_packages', function (Blueprint $table) {
            $table->boolean('includes_phone_line')->default(false);
        });
        DB::table('seller_packages')->whereIn('slug', ['plus', 'assisted'])->update(['includes_phone_line' => true]);
    }

    public function down(): void
    {
        Schema::table('seller_packages', fn (Blueprint $table) => $table->dropColumn('includes_phone_line'));
        Schema::dropIfExists('listing_phone_lines');
    }
};
