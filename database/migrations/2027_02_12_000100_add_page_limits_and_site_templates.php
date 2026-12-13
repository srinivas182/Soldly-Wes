<?php

use App\Domain\Site\Templates\SiteTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Page limits, AI allowances and ready-made templates by website tier (Sprint 30.7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agency_plans', function (Blueprint $table) {
            $table->unsignedInteger('page_limit')->nullable(); // null: unlimited
            $table->unsignedInteger('ai_allowance')->nullable(); // null: the site default
            $table->json('allowed_templates')->nullable(); // null: every template
        });

        Schema::create('site_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 80);
            $table->string('description', 300);
            $table->json('pages'); // [{title, slug, in_menu, sections}]
            $table->boolean('builtin')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        foreach (SiteTemplates::builtins() as $i => $template) {
            DB::table('site_templates')->insert([
                'key' => $template['key'], 'name' => $template['name'], 'description' => $template['description'],
                'pages' => json_encode($template['pages']), 'builtin' => true, 'active' => true, 'sort_order' => $i,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_templates');
        Schema::table('agency_plans', function (Blueprint $table) {
            $table->dropColumn(['page_limit', 'ai_allowance', 'allowed_templates']);
        });
    }
};
