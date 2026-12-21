<?php

use App\Domain\Site\Templates\SiteTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ten ready-made websites, each with a design of its own and the team on the home page (Sprint 51.7).
 * Built-in templates get the new layouts; four are added. Templates HQ made, and pages agencies
 * already have, are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (SiteTemplates::builtins() as $i => $template) {
            $row = ['name' => $template['name'], 'description' => $template['description'], 'pages' => json_encode($template['pages']),
                'builtin' => true, 'active' => true, 'sort_order' => $i, 'updated_at' => now()];
            DB::table('site_templates')->where('key', $template['key'])->exists()
                ? DB::table('site_templates')->where('key', $template['key'])->update($row)
                : DB::table('site_templates')->insert($row + ['key' => $template['key'], 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('site_templates')->whereIn('key', ['urban', 'boutique', 'family', 'newhomes'])->where('builtin', true)->delete();
    }
};
