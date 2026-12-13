<?php

namespace Tests\Feature\Seo;

use App\Domain\Marketing\Analytics\Channel;
use App\Domain\Marketing\Analytics\FunnelEvent;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class FunnelTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSE = 'http://homes.soldly.test';

    private const BROWSER = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();
        config(['soldly.domains.house' => 'homes.soldly.test']);
        $this->seed([AgencyPlanSeeder::class, SellerPackageSeeder::class, StorefrontSeeder::class]);
    }

    public function test_channels_are_detected_from_referrers_and_campaign_tags(): void
    {
        $this->assertSame(Channel::AiSearch, Channel::detect('chatgpt.com', []));
        $this->assertSame(Channel::AiSearch, Channel::detect('www.perplexity.ai', []));
        $this->assertSame(Channel::AiSearch, Channel::detect(null, ['utm_source' => 'chatgpt.com']));
        $this->assertSame(Channel::Organic, Channel::detect('www.google.com.au', []));
        $this->assertSame(Channel::Organic, Channel::detect('www.bing.com', []));
        $this->assertSame(Channel::Paid, Channel::detect('www.google.com.au', ['gclid' => 'x']));
        $this->assertSame(Channel::Paid, Channel::detect(null, ['utm_medium' => 'cpc']));
        $this->assertSame(Channel::Social, Channel::detect('l.facebook.com', []));
        $this->assertSame(Channel::Email, Channel::detect(null, ['utm_medium' => 'email']));
        $this->assertSame(Channel::Referral, Channel::detect('www.example.com.au', []));
        $this->assertSame(Channel::Direct, Channel::detect(null, []));
        $this->assertSame(Channel::Direct, Channel::detect('homes.soldly.test', [], 'homes.soldly.test'));
    }

    public function test_steps_are_recorded_with_the_first_channel_of_the_visit(): void
    {
        $this->withHeaders(['User-Agent' => self::BROWSER, 'Referer' => 'https://chatgpt.com/'])->get(self::HOUSE.'/')->assertOk();
        $this->withHeaders(['User-Agent' => self::BROWSER, 'Referer' => self::HOUSE.'/'])->get(self::HOUSE.'/estimate')->assertOk();

        $events = FunnelEvent::query()->orderBy('id')->get();
        $this->assertSame(['storefront_view', 'estimate_started'], $events->pluck('event')->all());
        $this->assertSame(['ai_search', 'ai_search'], $events->pluck('channel')->all());
        $this->assertSame('chatgpt.com', $events->first()?->referrer_host);
        $this->assertNull($events->last()?->referrer_host);
        $this->assertSame(1, $events->pluck('visitor')->unique()->count());
        $this->assertSame('storefront', $events->first()?->site);
    }

    public function test_crawlers_are_not_counted(): void
    {
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; GPTBot/1.2; +https://openai.com/gptbot)'])->get('http://localhost/for-agents');

        $this->assertSame(0, FunnelEvent::query()->count());
    }

    public function test_super_admin_sees_the_funnel_by_step_and_channel(): void
    {
        $this->withHeaders(['User-Agent' => self::BROWSER, 'Referer' => 'https://www.google.com.au/'])->get('http://localhost/for-agents');
        $this->post('http://localhost/enquiries', ['type' => 'partner', 'name' => 'Jess', 'email' => 'jess@example.test', 'phone' => '0412345678', 'agency_name' => 'Northbank']);

        $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create())
            ->get('http://localhost/admin/funnel?days=7')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/funnel')
                ->where('days', 7)
                ->where('steps.0.event', 'platform_view')
                ->where('steps.0.visits', 1)
                ->where('steps.1.event', 'demo_requested')
                ->where('steps.1.visits', 1)
                ->where('channels.0.channel', 'organic'));
    }
}
