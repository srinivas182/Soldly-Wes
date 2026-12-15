<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 42.1: starter courses carry a key and version so deploys can upgrade them in place (only when HQ hasn't
 * edited them); courses get "What you'll learn" points and a "last checked" date; learners get a weekly goal.
 */
return new class extends Migration
{
    private const V1 = [
        'winning-the-listing-appointment' => 'listing-appointment',
        'vendor-care-from-listing-to-settlement' => 'vendor-care',
        'negotiation-fundamentals' => 'negotiation',
        'working-with-buyers' => 'buyers',
        'upselling-your-services-with-integrity' => 'upselling',
        'reading-market-conditions' => 'market',
        'interviews-and-your-real-estate-career' => 'interviews',
    ];

    public function up(): void
    {
        Schema::table('academy_courses', function (Blueprint $table): void {
            $table->string('starter_key', 40)->nullable();
            $table->unsignedSmallInteger('starter_version')->default(0);
            $table->boolean('hq_edited')->default(false); // a person changed the content: never overwrite it
            $table->json('outcomes')->nullable(); // "What you'll learn"
            $table->date('checked_on')->nullable(); // content last checked (law and facts)
        });

        // The seven courses installed by Sprint 41.1 are version 1 of the starter library.
        foreach (self::V1 as $slug => $key) {
            DB::table('academy_courses')->whereNull('agency_id')->where('slug', $slug)
                ->update(['starter_key' => $key, 'starter_version' => 1]);
        }

        Schema::create('academy_learners', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekly_goal')->default(3); // lessons a week
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academy_learners');
        Schema::table('academy_courses', function (Blueprint $table): void {
            $table->dropColumn(['starter_key', 'starter_version', 'hq_edited', 'outcomes', 'checked_on']);
        });
    }
};
