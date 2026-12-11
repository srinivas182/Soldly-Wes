<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 12.2: elastic templates. SoldSolo's built-in templates (one per preset of each kind) are
 * stored here too, so agencies' copies, choices and the library (12.3) all point at one table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_templates', function (Blueprint $table) {
            $table->id();
            $table->string('owner', 12); // soldly, agency, designer
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('designer_id')->nullable(); // Sprint 12.3
            $table->foreignId('parent_id')->nullable()->constrained('marketing_templates')->nullOnDelete();
            $table->string('key', 60)->nullable()->unique(); // built-ins: brochure.classic
            $table->string('kind', 16);
            $table->string('name', 80);
            $table->string('description', 300)->nullable();
            $table->string('style', 40)->nullable();
            $table->json('layout');
            $table->string('status', 12)->default('published'); // draft, in_review, published, rejected, removed
            $table->unsignedInteger('price_cents')->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->boolean('locked')->default(false); // group templates offices can't change
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['owner', 'kind', 'status']);
            $table->index(['agency_id', 'kind']);
        });

        Schema::create('agency_template_choices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('moment', 16)->default('any');
            $table->foreignId('marketing_template_id')->constrained()->cascadeOnDelete();
            $table->boolean('locked')->default(false); // offices can't choose another
            $table->timestamps();
            $table->unique(['agency_id', 'office_id', 'kind', 'moment']);
        });

        Schema::create('listing_template_choices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->foreignId('marketing_template_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['listing_id', 'kind']);
        });

        // Library templates an agency has added (free, or bought in Sprint 12.3).
        Schema::create('agency_template_installs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketing_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('installed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agency_id', 'marketing_template_id']);
        });

        Schema::table('brand_kits', function (Blueprint $table) {
            $table->boolean('templates_per_listing')->default(true); // agents can switch a listing's templates
        });

        $now = now();
        $names = [
            'brochure' => ['classic' => 'Classic brochure', 'photo_led' => 'Photo-led brochure', 'compact' => 'Compact brochure'],
            'window_card' => ['hero_left' => 'Window card, photo left', 'hero_top' => 'Window card, photo on top'],
            'sign' => ['standard' => 'Signboard'],
            'social' => ['panel' => 'Social, photo and panel', 'photo' => 'Social, full photo'],
            'postcard' => ['classic' => 'Postcard'],
            'dl_flyer' => ['classic' => 'DL flyer'],
            'email' => ['hero' => 'Email, big photo', 'simple' => 'Email, simple'],
        ];
        foreach ($names as $kind => $presets) {
            foreach ($presets as $preset => $name) {
                DB::table('marketing_templates')->insert([
                    'owner' => 'soldly', 'key' => "{$kind}.{$preset}", 'kind' => $kind, 'name' => $name, 'style' => 'SoldSolo',
                    'layout' => json_encode(['preset' => $preset]), 'status' => 'published', 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('brand_kits', function (Blueprint $table) {
            $table->dropColumn('templates_per_listing');
        });
        Schema::dropIfExists('agency_template_installs');
        Schema::dropIfExists('listing_template_choices');
        Schema::dropIfExists('agency_template_choices');
        Schema::dropIfExists('marketing_templates');
    }
};
