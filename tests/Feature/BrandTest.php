<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 19.2: the SoldSolo brand, favicons and footer details reach every page.
 */
class BrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_carry_the_brand_details_and_icons(): void
    {
        config(['inertia.ssr.enabled' => false, 'soldly.legal.abn' => '12 345 678 901', 'soldly.same_as' => ['https://www.linkedin.com/company/soldsolo']]);

        $this->get('/login')
            ->assertOk()
            ->assertSee('<link rel="icon" href="/favicon.svg" type="image/svg+xml">', false)
            ->assertSee('<link rel="apple-touch-icon" href="/apple-touch-icon.png">', false)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('name', 'SoldSolo')
                ->where('brand.name', 'SoldSolo')
                ->where('brand.abn', '12 345 678 901')
                ->where('brand.social', ['https://www.linkedin.com/company/soldsolo'])
                ->has('brand.houseUrl'));
    }

    public function test_icons_and_manifest_exist_with_the_new_name(): void
    {
        foreach (['favicon.ico', 'favicon.svg', 'apple-touch-icon.png', 'icon-192.png', 'icon-512.png', 'icon-maskable-512.png'] as $file) {
            $this->assertFileExists(public_path($file));
        }
        config(['soldly.brand.name' => 'Soldly']);
        $manifest = $this->get('/manifest.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->json();
        $this->assertSame('Soldly', $manifest['name']); // from .env since Sprint 37.1
        $this->assertContains('maskable', array_column($manifest['icons'], 'purpose'));
    }

    public function test_the_brand_name_can_be_changed_in_settings(): void
    {
        config(['inertia.ssr.enabled' => false, 'soldly.brand.name' => 'Another Name']);

        $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page->where('name', 'Another Name')->where('brand.name', 'Another Name'));
    }
}
