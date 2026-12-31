<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\ShareSignInAcrossSubdomains;
use Tests\TestCase;

/** Sprint 70.13: one sign-in across the platform's subdomains (Parul's retest, 31 Dec 2026). */
final class SharedSignInTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['soldly.domains.platform' => 'soldsolo.com.au', 'session.domain' => null]);
    }

    public function test_the_platform_and_its_subdomains_share_one_sign_in(): void
    {
        foreach (['soldsolo.com.au', 'homes.soldsolo.com.au', 'northbank.soldsolo.com.au', 'NorthBank.SoldSolo.com.au'] as $host) {
            $this->assertSame('.soldsolo.com.au', ShareSignInAcrossSubdomains::sharedDomain($host), $host);
        }
    }

    public function test_an_agency_on_its_own_domain_keeps_its_own_sign_in(): void
    {
        foreach (['northbankrealty.com.au', 'soldsolo.com.au.evil.example', 'notsoldsolo.com.au'] as $host) {
            $this->assertNull(ShareSignInAcrossSubdomains::sharedDomain($host), $host);
        }
    }

    public function test_it_stays_off_locally_when_switched_off_or_when_the_environment_sets_a_domain(): void
    {
        config(['soldly.domains.platform' => 'localhost']);
        $this->assertNull(ShareSignInAcrossSubdomains::sharedDomain('localhost'));
        config(['soldly.domains.platform' => '127.0.0.1']);
        $this->assertNull(ShareSignInAcrossSubdomains::sharedDomain('127.0.0.1'));

        config(['soldly.domains.platform' => 'soldsolo.com.au', 'soldly.shared_sign_in' => false]);
        $this->assertNull(ShareSignInAcrossSubdomains::sharedDomain('homes.soldsolo.com.au'));

        config(['soldly.shared_sign_in' => true, 'session.domain' => '.example.com']);
        $this->assertNull(ShareSignInAcrossSubdomains::sharedDomain('homes.soldsolo.com.au'));
    }

    public function test_the_session_cookie_is_set_for_the_whole_platform_domain(): void
    {
        $base = (string) config('session.cookie');
        $cookie = collect($this->get('http://homes.soldsolo.com.au/login')->headers->getCookies())
            ->first(fn ($c) => $c->getName() === $base.'_all');
        $this->assertNotNull($cookie, 'no shared session cookie');
        $this->assertSame('.soldsolo.com.au', $cookie->getDomain());
    }
}
