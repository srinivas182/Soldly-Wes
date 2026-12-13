<?php

use App\Domain\Site\Templates\SiteTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The redesigned ready-made websites (Sprint 30.7b): built-in templates get their new layouts,
 * photos and wording. Templates HQ made, and pages agencies already have, are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (SiteTemplates::builtins() as $i => $template) {
            DB::table('site_templates')->updateOrInsert(['key' => $template['key']], [
                'name' => $template['name'], 'description' => $template['description'], 'pages' => json_encode($template['pages']),
                'builtin' => true, 'sort_order' => $i, 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Nothing to undo: the old content is not kept.
    }
};
