<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tailored MCS cards from background research, within themes HQ approves (Sprint 35.4). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcs_angles', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 80);
            $table->string('description', 300); // what the theme offers, for Claude and for HQ
            $table->string('mode', 8)->default('review'); // review (HQ approves every card), auto, paused
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
        $now = now();
        DB::table('mcs_angles')->insert([
            ['key' => 'apps_saas', 'name' => 'Apps and platforms', 'description' => 'Turning a business idea into a web or mobile app or a SaaS platform, in any industry outside real estate.', 'mode' => 'review', 'sort' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'ai_automation', 'name' => 'AI and automation', 'description' => 'Automating repetitive office work and adding AI assistants to a business, outside real estate tools.', 'mode' => 'review', 'sort' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'side_business', 'name' => 'A side business', 'description' => 'Technology for a second business or a family member\'s business: bookings, online shops, memberships.', 'mode' => 'review', 'sort' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'community_training', 'name' => 'Community and training', 'description' => 'Platforms for training, coaching, clubs or community groups the person is part of.', 'mode' => 'review', 'sort' => 4, 'created_at' => $now, 'updated_at' => $now],
        ]);
        Schema::create('mcs_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('profile')->nullable();   // the short interest profile
            $table->json('facts')->nullable();     // the business facts it was written from (aggregates only)
            $table->string('milestone', 40)->nullable();
            $table->string('angle', 40)->nullable();
            $table->string('headline', 120)->nullable();
            $table->string('body', 400)->nullable();
            $table->string('status', 10)->default('pending'); // pending (HQ reviews), approved, auto, blocked
            $table->string('blocked_reason', 200)->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'generated_at']);
        });
        Schema::table('mcs_events', function (Blueprint $table): void {
            $table->string('angle', 40)->nullable();
            $table->foreignId('profile_id')->nullable()->constrained('mcs_profiles')->nullOnDelete();
            $table->index(['angle', 'event']);
        });
    }

    public function down(): void
    {
        Schema::table('mcs_events', function (Blueprint $table): void {
            $table->dropIndex(['angle', 'event']);
            $table->dropConstrainedForeignId('profile_id');
            $table->dropColumn('angle');
        });
        Schema::dropIfExists('mcs_profiles');
        Schema::dropIfExists('mcs_angles');
    }
};
