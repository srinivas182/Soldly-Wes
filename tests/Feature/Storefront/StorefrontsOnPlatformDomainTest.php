<?php

namespace Tests\Feature\Storefront;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\StorefrontResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sprint 18.8: storefronts live directly under the platform domain (harbour.soldsolo.com.au)
 * instead of a separate stores. level, alongside SoldSolo's own homes. and developers. hosts.
 */
class StorefrontsOnPlatformDomainTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.platform' => 'soldly.test', 'soldly.domains.storefront_base' => 'soldly.test',
            'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.developers' => 'developers.soldly.test', 'soldly.domains.tls_ask_key' => 'ask-key']);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour']);
    }

    public function test_each_host_goes_to_the_right_site(): void
    {
        $resolver = app(StorefrontResolver::class);

        $this->assertSame(StorefrontResolver::PLATFORM, $resolver->resolve('soldly.test'));
        $this->assertSame(StorefrontResolver::PLATFORM, $resolver->resolve('www.soldly.test'));
        $this->assertSame(StorefrontResolver::DEVELOPERS, $resolver->resolve('developers.soldly.test'));
        $this->assertTrue($resolver->resolve('homes.soldly.test')?->is_house);
        $this->assertSame('harbour', $resolver->resolve('harbour.soldly.test')?->slug);
        $this->assertNull($resolver->resolve('nobody.soldly.test'));

        $this->get('http://harbour.soldly.test/')->assertOk();
        $this->get('http://nobody.soldly.test/')->assertNotFound();
        $this->assertSame('harbour.soldly.test', Storefront::query()->where('slug', 'harbour')->sole()->host());
    }

    public function test_certificates_cover_storefronts_and_soldlys_own_hosts_only(): void
    {
        foreach (['harbour.soldly.test', 'homes.soldly.test', 'developers.soldly.test', 'soldly.test', 'www.soldly.test'] as $host) {
            $this->get('/internal/tls/allow?key=ask-key&domain='.$host)->assertOk();
        }
        foreach (['nobody.soldly.test', 'www.harbour.soldly.test', 'evil.example'] as $host) {
            $this->get('/internal/tls/allow?key=ask-key&domain='.$host)->assertNotFound();
        }
    }
}
