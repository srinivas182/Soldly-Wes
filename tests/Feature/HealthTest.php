<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_framework_health_endpoint_reports_the_app_is_up(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_readiness_endpoint_checks_dependencies(): void
    {
        $this->get('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database', 'ok')
            ->assertJsonPath('checks.cache', 'ok')
            ->assertJsonPath('checks.storage', 'ok');
    }

    public function test_readiness_endpoint_lists_launch_warnings_without_failing(): void
    {
        config(['services.turnstile.secret_key' => null, 'soldly.legal.reviewed' => false]);
        $this->get('/health')->assertOk()->assertJsonPath('warnings', ['bot_protection_not_configured', 'legal_pages_not_reviewed']);

        config(['services.turnstile.secret_key' => 'secret', 'soldly.legal.reviewed' => true]);
        $this->get('/health')->assertOk()->assertJsonPath('warnings', []);
    }

    public function test_home_page_renders(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_app_is_named_soldly(): void
    {
        $this->assertSame('SoldSolo', config('app.name'));
    }
}
