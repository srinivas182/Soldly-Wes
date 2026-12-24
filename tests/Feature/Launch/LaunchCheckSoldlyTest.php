<?php

namespace Tests\Feature\Launch;

use App\Domain\Agency\Models\Agency;
use App\Http\Controllers\HealthController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Sprint 32.4: the launch check covers portals through Soldly, SRE, the AI choice, the move and the scheduler. */
class LaunchCheckSoldlyTest extends TestCase
{
    use RefreshDatabase;

    private function ready(array $extra = []): void
    {
        $agency = Agency::factory()->create();
        User::factory()->superAdmin()->withTwoFactor()->create();
        config(array_merge(['app.env' => 'production', 'app.debug' => false, 'app.url' => 'https://soldsolo.com.au', 'soldly.demo.enabled' => false,
            'soldly.demo.test_two_factor_code' => null, 'soldly.legal.entity_name' => 'SoldSolo Pty Ltd', 'soldly.legal.abn' => '12 345 678 901',
            'soldly.contact.enquiries_email' => 'hello@soldsolo.com.au', 'soldly.contact.support_email' => 'help@soldsolo.com.au',
            'soldly.contact.privacy_email' => 'privacy@soldsolo.com.au', 'mail.default' => 'smtp', 'syndication.house_agency_id' => (string) $agency->id,
            'services.stripe.secret' => 'sk_test_x', 'services.stripe.webhook_secrets' => ['whsec_x'],
            'messaging.twilio.account_sid' => 'AC1', 'messaging.twilio.auth_token' => 'x', 'messaging.twilio.sms_from' => '+61400000000',
            'session.encrypt' => true, 'session.secure' => true], $extra)); // Sprint 62.1
    }

    public function test_it_lists_the_new_items_with_what_to_do(): void
    {
        $this->ready(['ai.driver' => 'bedrock', 'ai.bedrock.region' => 'us-east-1', 'sre.statements_email' => null]);

        $this->assertSame(0, Artisan::call('soldly:launch:check'));
        $out = Artisan::output();
        $this->assertStringContainsString('Set AI_DRIVER=anthropic and ANTHROPIC_API_KEY', $out); // US Bedrock does not count
        $this->assertStringContainsString("enter Soldly's", $out);
        $this->assertStringContainsString('Set SRE_STATEMENTS_EMAIL', $out);
        $this->assertStringContainsString('Start the scheduler container', $out);
    }

    public function test_the_claude_api_or_australian_bedrock_counts_as_ai(): void
    {
        $this->ready(['ai.driver' => 'anthropic', 'ai.anthropic.key' => 'sk-ant-x']);
        Artisan::call('soldly:launch:check');
        $this->assertStringNotContainsString('Set AI_DRIVER=anthropic', Artisan::output());

        $this->ready(['ai.driver' => 'bedrock', 'ai.bedrock.region' => 'ap-southeast-2']);
        Artisan::call('soldly:launch:check');
        $this->assertStringNotContainsString('Set AI_DRIVER=anthropic', Artisan::output());
    }

    public function test_going_live_needs_the_scheduler_and_soldlys_portal_accounts(): void
    {
        $this->ready();
        Cache::put(HealthController::HEARTBEAT, now()->getTimestamp());
        Artisan::call('soldly:launch:check');
        $this->assertStringNotContainsString('Start the scheduler container', Artisan::output());

        Cache::forget(HealthController::HEARTBEAT);
        $this->assertSame(1, Artisan::call('soldly:launch:check', ['--live' => true]));
        $this->assertStringContainsString('Start the scheduler container', Artisan::output());
    }

    public function test_after_the_move_the_old_address_must_redirect(): void
    {
        $this->ready(['soldly.brand.domain' => 'soldly.com.au', 'app.url' => 'https://soldly.com.au', 'soldly.domains.legacy_hosts' => '']);
        $this->assertSame(1, Artisan::call('soldly:launch:check'));
        $this->assertStringContainsString('Set SOLDLY_LEGACY_HOSTS', Artisan::output());

        config(['soldly.domains.legacy_hosts' => 'soldsolo.com.au=soldly.com.au']);
        $this->assertSame(0, Artisan::call('soldly:launch:check'));
        $this->assertStringNotContainsString('Set SOLDLY_LEGACY_HOSTS', Artisan::output());
        $this->assertStringNotContainsString('APP_URL should be on', Artisan::output());
    }
}
