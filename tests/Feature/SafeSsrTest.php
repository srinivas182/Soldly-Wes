<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Sprint 18.12: the home page still renders (in the browser) when the SSR server is broken.
 */
class SafeSsrTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => true, 'inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false]);
        if (! is_file(base_path('bootstrap/ssr/ssr.js')) && ! is_file(base_path('bootstrap/ssr/ssr.mjs'))) {
            config(['inertia.ssr.bundle' => __FILE__]); // any existing file: dispatch only checks that it exists
        }
    }

    public function test_a_reply_without_head_and_body_falls_back_to_browser_rendering(): void
    {
        Http::fake(['ssr.test:13714/*' => Http::response(['error' => 'bad'], 200)]);

        $this->get('/')->assertOk()->assertSee('data-page', false);
    }

    public function test_an_unreachable_ssr_server_falls_back_to_browser_rendering(): void
    {
        Http::fake(['ssr.test:13714/*' => Http::response('', 500)]);

        $this->get('/')->assertOk()->assertSee('data-page', false);
    }

    public function test_a_working_ssr_server_is_used(): void
    {
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => ['<title>SSR</title>'], 'body' => '<div id="app">rendered on the server</div>'], 200)]);

        $this->get('/')->assertOk()->assertSee('rendered on the server', false);
    }
}
