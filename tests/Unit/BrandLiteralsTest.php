<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The brand people read comes from .env (SOLDLY_BRAND_NAME, SOLDLY_BRAND_DOMAIN) (Sprint 37.1).
 * Server code and config never type it: use Brand::name(), Brand::domain(), or "{brand}" and
 * "{domain}" in fixed text read through Brand::text(). Comments are fine. Pages are covered by
 * the build (vite.brand.js), and commands are for HQ only.
 */
class BrandLiteralsTest extends TestCase
{
    private const ALLOWED = ['app/Support/Brand.php', 'config/soldly.php', 'config/app.php'];

    public function test_no_server_text_types_the_brand(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/app'));
        $paths = [];
        foreach ($files as $f) {
            if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
                $paths[] = $f->getPathname();
            }
        }
        foreach (glob($root.'/config/*.php') ?: [] as $f) {
            $paths[] = $f;
        }
        foreach ($paths as $path) {
            $relative = substr($path, strlen($root) + 1);
            if (in_array($relative, self::ALLOWED, true) || str_starts_with($relative, 'app/Console/Commands/')) {
                continue;
            }
            $previous = [];
            foreach (token_get_all((string) file_get_contents($path)) as $token) {
                if (is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)
                    && preg_match('/SoldSolo|Soldly(?![A-Za-z_-])|soldsolo\.com\.au|soldly\.com\.au/', $token[1]) === 1
                    // The fallback in env('SOLDLY_BRAND_NAME', 'Soldly') is where the default lives.
                    && ! (($previous[0] ?? null) === ',' && preg_match("/^'SOLDLY_BRAND_(NAME|DOMAIN)'$/", (string) ($previous[1] ?? '')) === 1)) {
                    $found[] = $relative.':'.$token[2];
                }
                if (! is_array($token) || $token[0] !== T_WHITESPACE) {
                    array_unshift($previous, is_array($token) ? $token[1] : $token);
                    $previous = array_slice($previous, 0, 2);
                }
            }
        }
        $this->assertSame([], $found, 'Use Brand::name(), Brand::domain() or "{brand}"/"{domain}" with Brand::text(), so the name follows .env.');
    }
}
