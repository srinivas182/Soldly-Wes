<?php

namespace Tests\Feature\Developer;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The live server installs without dev packages. Found on 1 Jan 2027: the API reference used Symfony Yaml, which was
 * only there as a dev package, so developers.soldsolo.com.au/docs/reference-v2 failed on the live site.
 */
class ProductionPackagesTest extends TestCase
{
    public function test_packages_the_app_uses_are_installed_in_production(): void
    {
        $require = array_keys((array) json_decode((string) file_get_contents(base_path('composer.json')), true)['require']);
        foreach (File::allFiles(app_path()) as $file) {
            if (str_contains($file->getContents(), 'use Symfony\\Component\\Yaml\\')) {
                $this->assertContains('symfony/yaml', $require, $file->getRelativePathname().' uses Symfony Yaml, so it must be in "require".');
            }
        }
    }
}
