<?php

namespace Tests\Feature\Platform;

use App\Domain\Crm\Notifications\CrmFailing;
use App\Domain\Storefront\Domains\OwnDomains;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use App\Support\Brand;
use App\Support\LegacyHosts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 32.3: the brand is a setting, and old addresses redirect to the new ones. */
class MoveToSoldlyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'inertia.ssr.enabled' => false,
            'soldly.domains.platform' => 'soldly.test',
            'soldly.domains.platform_aliases' => ['old.test', 'www.old.test'],
            'soldly.domains.legacy_hosts' => 'old.test=soldly.test,homes.old.test=homes.soldly.test,.old.test=.soldly.test',
        ]);
    }

    public function test_what_people_read_follows_the_brand_setting(): void
    {
        $this->assertSame('SoldSolo', Brand::name());
        config(['soldly.brand.name' => 'Soldly', 'soldly.brand.domain' => 'soldly.com.au']);
        $this->assertSame('Being looked at by Soldly on soldly.com.au', Brand::text('Being looked at by SoldSolo on soldsolo.com.au'));

        $mail = (new CrmFailing('Rex', 'The key was revoked.'))->toMail(User::factory()->create());
        $text = (string) $mail->subject.' '.implode(' ', $mail->introLines);
        $this->assertStringContainsString('Soldly', $text);
        $this->assertStringNotContainsString('SoldSolo', $text);

        $this->get('http://soldly.test/')->assertInertia(fn (AssertableInertia $page) => $page->where('brand.name', 'Soldly'));
    }

    public function test_old_addresses_redirect_to_the_same_page(): void
    {
        $this->get('http://old.test/buy?suburb=manly')->assertStatus(301)->assertRedirect('https://soldly.test/buy?suburb=manly');
        $this->get('http://www.old.test/sell')->assertStatus(301)->assertRedirect('https://soldly.test/sell');
        $this->get('http://homes.old.test/estimate')->assertRedirect('https://homes.soldly.test/estimate');
        $this->get('http://harbour.old.test/properties')->assertRedirect('https://harbour.soldly.test/properties');
        $this->assertNull(app(LegacyHosts::class)->target('soldly.test'));
    }

    public function test_webhooks_feeds_callbacks_and_posts_still_work_on_old_addresses(): void
    {
        $this->assertNotSame(301, $this->post('http://old.test/webhooks/stripe', [])->status());
        $this->assertNotSame(301, $this->get('http://old.test/feeds/reaxml/not-a-token.xml')->status());
        $this->assertNotSame(301, $this->get('http://old.test/agency/socialrealestate/callback?code=x')->status());
        $this->assertNotSame(301, $this->get('http://old.test/up')->status());
    }

    public function test_old_addresses_keep_their_certificates(): void
    {
        Storefront::query()->create(['is_house' => true, 'name' => 'House', 'slug' => 'house']);
        $this->assertTrue(app(OwnDomains::class)->tlsAllowed('old.test'));
        $this->assertTrue(app(OwnDomains::class)->tlsAllowed('anything.old.test'));
        $this->assertFalse(app(OwnDomains::class)->tlsAllowed('someone-else.example'));
    }
}
