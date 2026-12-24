<?php

namespace Tests\Feature\Launch;

use App\Console\Commands\LaunchCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** Sprint 62.1: the launch check covers the security settings. */
class LaunchCheckSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_the_security_settings_with_what_to_do(): void
    {
        config(['session.encrypt' => false, 'session.secure' => false, 'compliance.vault.clamd' => null, 'soldly.security.cloudflare' => false]);

        $this->assertSame(1, Artisan::call('soldly:launch:check'));
        $out = Artisan::output();
        $this->assertStringContainsString('Set SESSION_ENCRYPT=true.', $out);
        $this->assertStringContainsString('Set SESSION_SECURE_COOKIE=true.', $out);
        $this->assertStringContainsString('Set CLAMD_SOCKET=clamav:3310', $out);
        $this->assertStringContainsString('SOLDLY_BEHIND_CLOUDFLARE=true', $out);
    }

    public function test_spare_copies_of_the_env_file_are_found(): void
    {
        $dir = sys_get_temp_dir().'/env-'.uniqid();
        mkdir($dir);
        foreach (['.env', '.env.example', '.env.bak.2026-12-11-1611', '.env.old'] as $name) {
            file_put_contents("{$dir}/{$name}", 'APP_KEY=x');
        }

        $this->assertSame(['.env.bak.2026-12-11-1611', '.env.old'], LaunchCheck::secretCopies($dir));

        array_map('unlink', glob("{$dir}/.env*") ?: []);
        rmdir($dir);
    }
}
