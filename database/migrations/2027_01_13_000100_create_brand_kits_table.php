<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 12.1: brand kits. One kit per agency (office_id null) and optional office kits that
 * change only what the agency hasn't locked. The storefront's logo and colour are copied in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_kits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('logo_path')->nullable();
            $table->string('logo_reversed_path')->nullable();
            $table->string('icon_path')->nullable();
            $table->json('colours')->nullable(); // primary, secondary, accent
            $table->string('heading_font', 32)->nullable();
            $table->string('body_font', 32)->nullable();
            $table->string('licensee_name', 160)->nullable();
            $table->string('licence_number', 64)->nullable();
            $table->string('abn', 20)->nullable();
            $table->string('disclaimer', 400)->nullable();
            $table->string('tone', 160)->nullable();
            $table->string('avoid_words', 300)->nullable();
            $table->string('tagline', 140)->nullable(); // office kits
            $table->string('hero_path')->nullable(); // office kits
            $table->json('locked')->nullable(); // parts offices can't change
            $table->boolean('approve_headshots')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agency_id', 'office_id']);
        });

        Schema::table('agent_profiles', function (Blueprint $table) {
            $table->string('tagline', 80)->nullable();
            $table->string('pending_photo_path')->nullable();
            $table->timestamp('photo_approved_at')->nullable();
        });

        // Copy each agency storefront's logo and colour into a new agency kit.
        $now = now();
        foreach (DB::table('storefronts')->whereNotNull('agency_id')->get(['agency_id', 'logo_path', 'primary_color']) as $s) {
            DB::table('brand_kits')->insert([
                'agency_id' => $s->agency_id, 'logo_path' => $s->logo_path,
                'colours' => json_encode(['primary' => $s->primary_color]),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('agent_profiles', function (Blueprint $table) {
            $table->dropColumn(['tagline', 'pending_photo_path', 'photo_approved_at']);
        });
        Schema::dropIfExists('brand_kits');
    }
};
