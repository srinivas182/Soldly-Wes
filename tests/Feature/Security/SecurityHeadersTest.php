<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 22.1: security headers on every web page. */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_cannot_be_framed_by_other_sites_and_limit_browser_features(): void
    {
        config(['inertia.ssr.enabled' => false]);

        $response = $this->get('/login')->assertOk();

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("object-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('camera=()', (string) $response->headers->get('Permissions-Policy'));
        $this->assertStringContainsString('microphone=(self)', (string) $response->headers->get('Permissions-Policy'));
    }

    public function test_the_password_reset_forms_are_rate_limited(): void
    {
        $limited = false;
        for ($i = 0; $i < 30 && ! $limited; $i++) {
            $limited = $this->post('/forgot-password', ['email' => 'someone@example.test'])->getStatusCode() === 429;
        }
        $this->assertTrue($limited, 'forgot-password should be rate limited');

        $limited = false;
        for ($i = 0; $i < 15 && ! $limited; $i++) {
            $limited = $this->post('/reset-password', ['token' => 'x', 'email' => 'someone@example.test', 'password' => 'Secret-123456', 'password_confirmation' => 'Secret-123456'])->getStatusCode() === 429;
        }
        $this->assertTrue($limited, 'reset-password should be rate limited');
    }

    public function test_pages_say_how_long_the_server_took_without_details(): void
    {
        config(['inertia.ssr.enabled' => false]);

        $timing = (string) $this->get('/login')->headers->get('Server-Timing');
        $this->assertMatchesRegularExpression('/^app;dur=\d+(\.\d)?$/', $timing);
    }
}
