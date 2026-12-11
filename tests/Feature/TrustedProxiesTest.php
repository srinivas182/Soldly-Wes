<?php

namespace Tests\Feature;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Docker deploy (Sprint 18.7): the app sits behind Caddy, so it must trust Caddy's forwarded
 * headers when told to, and only then.
 */
class TrustedProxiesTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('TRUSTED_PROXIES');
        TrustProxies::flushState();
        parent::tearDown();
    }

    public function test_forwarded_https_is_ignored_unless_proxies_are_trusted(): void
    {
        $this->defineSchemeRoute();

        $this->get('/_scheme', $this->forwarded())->assertSeeText('http 203.0.113.9');
    }

    public function test_the_edge_server_is_trusted_when_configured(): void
    {
        putenv('TRUSTED_PROXIES=*');
        $this->refreshApplication();
        $this->defineSchemeRoute();

        $this->assertSame('*', config('soldly.trusted_proxies'));
        $this->get('/_scheme', $this->forwarded())->assertSeeText('https 198.51.100.7');
    }

    public function test_a_list_of_proxy_addresses_is_trusted(): void
    {
        putenv('TRUSTED_PROXIES=10.0.0.1, 203.0.113.9');
        $this->refreshApplication();
        $this->defineSchemeRoute();

        $this->get('/_scheme', $this->forwarded())->assertSeeText('https 198.51.100.7');
    }

    public function test_a_forwarded_prefix_from_a_visitor_never_changes_links(): void
    {
        putenv('TRUSTED_PROXIES=*');
        $this->refreshApplication();
        Route::get('/_url', fn (Request $request) => url('/reset-password/abc'));

        $this->get('/_url', [...$this->forwarded(), 'X-Forwarded-Prefix' => '/evil'])
            ->assertSeeText('https://localhost/reset-password/abc')->assertDontSeeText('/evil');
    }

    private function defineSchemeRoute(): void
    {
        Route::get('/_scheme', fn (Request $request) => $request->getScheme().' '.$request->ip());
    }

    /**
     * @return array<string, string>
     */
    private function forwarded(): array
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);

        return ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '198.51.100.7'];
    }
}
