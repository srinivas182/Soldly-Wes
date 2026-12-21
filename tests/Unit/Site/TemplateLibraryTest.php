<?php

namespace Tests\Unit\Site;

use App\Domain\Site\SectionTypes;
use App\Domain\Site\SiteLooks;
use App\Domain\Site\Templates\TemplateLibrary;
use PHPUnit\Framework\TestCase;

/** Sprint 51.7 (owner 21 Dec 2026): ten agency templates, each with a design of its own. */
class TemplateLibraryTest extends TestCase
{
    public function test_ten_templates_each_with_its_own_top_of_page_design_and_the_team_on_the_home_page(): void
    {
        $templates = TemplateLibrary::all();
        $this->assertCount(10, $templates);
        $heroStyles = [];
        foreach ($templates as $t) {
            $this->assertArrayHasKey($t['key'], SiteLooks::LOOKS, "{$t['key']} has a look");
            $home = $t['pages'][0]['sections'];
            $this->assertSame('hero', $home[0]['type']);
            $heroStyles[] = $home[0]['data']['style'];
            $this->assertArrayHasKey($home[0]['data']['style'], SectionTypes::TYPES['hero']['fields']['style']['options']);
            $this->assertContains('team', array_column($home, 'type'), "{$t['key']} shows the team");
            $this->assertContains('listings', array_column($home, 'type'));
        }
        $this->assertSame($heroStyles, array_values(array_unique($heroStyles)), 'No two templates share a top-of-page design.');
        $rentals = collect($templates)->firstWhere('key', 'rentals');
        $this->assertSame('rent', $rentals['pages'][0]['sections'][0]['data']['search_default']);
    }

    public function test_every_photo_exists_and_no_placeholder_is_left(): void
    {
        $json = (string) json_encode(TemplateLibrary::all(), JSON_UNESCAPED_SLASHES);
        $this->assertDoesNotMatchRegularExpression('/\{p\d\}/', $json);
        preg_match_all('#/images/site-templates/library/[a-z0-9-]+\.jpg#', $json, $m);
        $this->assertNotEmpty($m[0]);
        foreach (array_unique($m[0]) as $path) {
            $this->assertFileExists(dirname(__DIR__, 3).'/public'.$path);
        }
    }
}
