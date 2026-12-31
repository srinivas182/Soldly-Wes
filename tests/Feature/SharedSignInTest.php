<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Storefront\Models\Storefront;
use App\Http\Middleware\ShareSignInAcrossSubdomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 70.13: one sign-in across the platform's subdomains (Parul's retest, 31 Dec 2026). */
final class SharedSignInTest extends TestCase
{
    use RefreshDatabase;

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

    /** Sprint 71.8 (Akshay, 31 Dec): the old one-host XSRF-TOKEN broke sign-out until it is expired, once. */
    public function test_the_old_one_host_cookies_are_expired_once(): void
    {
        $base = (string) config('session.cookie');
        $cookies = collect($this->withUnencryptedCookies(['XSRF-TOKEN' => 'old'])->get('http://homes.soldsolo.com.au/login')->headers->getCookies());
        $expired = $cookies->filter(fn ($c) => $c->getDomain() === null && $c->getExpiresTime() > 0 && $c->getExpiresTime() < time());
        $this->assertEqualsCanonicalizing(['XSRF-TOKEN', $base], $expired->map(fn ($c) => $c->getName())->values()->all());
        $this->assertSame('.soldsolo.com.au', $cookies->first(fn ($c) => $c->getName() === 'XSRF-TOKEN' && $c->getExpiresTime() > time())?->getDomain()); // the shared one stays
        $marker = $cookies->first(fn ($c) => $c->getName() === ShareSignInAcrossSubdomains::CLEANED);
        $this->assertSame('.soldsolo.com.au', $marker?->getDomain());

        // Once cleared, nothing is expired again.
        $again = collect($this->withUnencryptedCookies(['XSRF-TOKEN' => 'x', ShareSignInAcrossSubdomains::CLEANED => '1'])->get('http://homes.soldsolo.com.au/login')->headers->getCookies());
        $this->assertNull($again->first(fn ($c) => $c->getDomain() === null && $c->getExpiresTime() > 0 && $c->getExpiresTime() < time()));
    }

    /** Sprint 71.8 (Akshay, 31 Dec): HQ on homes.soldsolo.com.au/admin goes to the platform, not a 404. */
    public function test_hq_pages_on_a_storefront_address_go_to_the_platform(): void
    {
        config(['soldly.domains.house' => 'homes.soldsolo.com.au']);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->get('http://homes.soldsolo.com.au/admin/approvals?x=1')->assertRedirect('http://soldsolo.com.au/admin/approvals?x=1');
    }
}
