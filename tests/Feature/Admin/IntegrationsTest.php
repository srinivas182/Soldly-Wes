<?php

namespace Tests\Feature\Admin;

use App\Domain\Ai\AiClients;
use App\Domain\Ai\AnthropicClient;
use App\Domain\Ai\BedrockClient;
use App\Domain\Demo\Demo;
use App\Domain\Integrations\IntegrationSettings;
use App\Domain\Integrations\Models\IntegrationSetting;
use App\Domain\Shared\Audit\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Admin › Integrations (Sprint 28.1). */
class IntegrationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['soldly.demo.enabled' => false, 'ai.driver' => 'none', 'mail.default' => 'array', 'messaging.twilio.account_sid' => null]);
        IntegrationSettings::apply(app('config'));
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create(['email' => 'srini@mcs.example']);
    }

    private function confirmed(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_staff_see_every_integration_and_its_status(): void
    {
        config(['messaging.twilio.account_sid' => 'AC123', 'messaging.twilio.auth_token' => 'tok', 'messaging.twilio.sms_from' => '+61400000001']);
        IntegrationSettings::apply(app('config'));

        $this->actingAs(User::factory()->support()->withTwoFactor()->create())->get('/admin/integrations')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/integrations/index')
                ->where('integrations.0.key', 'ai')->where('integrations.0.status', 'not_set')
                ->where('integrations.2.key', 'sms')->where('integrations.2.status', 'server'));
        $this->actingAs(User::factory()->create())->get('/admin/integrations')->assertForbidden();
    }

    public function test_a_super_admin_saves_keys_that_are_encrypted_masked_used_and_audited(): void
    {
        $this->get('/admin/integrations/ai')->assertRedirect(); // not signed in
        $this->actingAs($this->admin)->get('/admin/integrations/ai')->assertRedirect('/confirm-password');

        $this->confirmed()->put('/admin/integrations/ai', ['driver' => 'bedrock', 'bedrock_key' => 'AKIAEXAMPLE123', 'bedrock_secret' => 'super-secret-value-9z9z', 'bedrock_region' => 'ap-southeast-2'])
            ->assertSessionHasNoErrors()->assertRedirect();

        // Stored encrypted; in use now; the AI client follows.
        $raw = (string) DB::table('integration_settings')->where('key', 'ai')->value('values');
        $this->assertStringNotContainsString('super-secret-value', $raw);
        $this->assertSame('bedrock', config('ai.driver'));
        $this->assertSame('super-secret-value-9z9z', config('ai.bedrock.secret'));
        $this->assertInstanceOf(BedrockClient::class, AiClients::make());

        // The browser only ever sees the last four characters.
        $this->confirmed()->get('/admin/integrations/ai')->assertOk()->assertDontSee('super-secret-value')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/integrations/show')
                ->where('integration.status', 'connected')
                ->where('integration.fields.2.name', 'bedrock_secret')->where('integration.fields.2.value', null)->where('integration.fields.2.masked', '•••• 9z9z')
                ->where('integration.fields.2.source', 'page')->where('integration.fields.1.value', 'AKIAEXAMPLE123'));

        // A blank secret keeps it; "remove" brings back the server's value.
        $this->confirmed()->put('/admin/integrations/ai', ['driver' => 'bedrock', 'bedrock_secret' => ''])->assertSessionHas('status', 'Nothing changed.');
        $this->assertSame('super-secret-value-9z9z', config('ai.bedrock.secret'));
        $this->confirmed()->put('/admin/integrations/ai', ['driver' => 'none', 'clear' => ['bedrock_secret']]);
        $this->assertEmpty(config('ai.bedrock.secret')); // back to the server's value (none here)
        $this->assertSame('none', config('ai.driver'));

        $log = AuditLog::query()->where('event', 'integration.updated')->latest('id')->firstOrFail();
        $this->assertStringNotContainsString('super-secret', (string) json_encode($log->toArray()));
        $this->assertSame(['driver', 'bedrock_secret'], $log->new_values['fields']);
    }

    public function test_settings_saved_on_the_page_are_laid_over_the_server_at_start_up(): void
    {
        config(['valuation.address.driver' => 'suburbs']);
        IntegrationSettings::apply(app('config'));
        IntegrationSetting::query()->create(['key' => 'address', 'values' => ['driver' => 'addressfinder', 'addressfinder_key' => 'KEY1', 'addressfinder_secret' => 'SECRET1']]);
        cache()->flush();

        IntegrationSettings::apply(app('config')); // as at start-up
        $this->assertSame('addressfinder', config('valuation.address.driver'));
        $this->assertSame('SECRET1', config('valuation.address.addressfinder.secret'));
    }

    public function test_support_staff_cannot_change_or_test(): void
    {
        $support = User::factory()->support()->withTwoFactor()->create();
        $this->confirmed($support)->get('/admin/integrations/email')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', false));
        $this->confirmed($support)->put('/admin/integrations/email', ['mailer' => 'log'])->assertForbidden();
        $this->confirmed($support)->post('/admin/integrations/email/test')->assertForbidden();
        $this->assertSame(0, IntegrationSetting::query()->count());
    }

    public function test_the_claude_api_test_and_the_model_names(): void
    {
        $this->assertSame('claude-sonnet-4-5-20250929', AnthropicClient::model('au.anthropic.claude-sonnet-4-5-20250929-v1:0'));
        $this->assertSame('claude-haiku-4-5-20251001', AnthropicClient::model('au.anthropic.claude-haiku-4-5-20251001-v1:0'));

        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'Connection works.']], 'usage' => ['input_tokens' => 9, 'output_tokens' => 3]])]);
        $this->confirmed()->put('/admin/integrations/ai', ['driver' => 'anthropic', 'anthropic_key' => 'sk-ant-test-1234567890']);
        $this->assertInstanceOf(AnthropicClient::class, AiClients::make());

        $this->confirmed()->post('/admin/integrations/ai/test')->assertSessionHas('status', fn ($s) => str_contains((string) $s, 'Test passed. Connected to the Claude API'));
        Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('x-api-key', 'sk-ant-test-1234567890') && $r['model'] === 'claude-haiku-5-5');
        $row = IntegrationSetting::query()->where('key', 'ai')->sole();
        $this->assertTrue($row->test_ok);
    }

    public function test_brevo_email_checks_the_key_and_sends_through_the_api(): void
    {
        Http::fake([
            'api.brevo.com/v3/account' => Http::response(['email' => 'srini@mcs.example']),
            'api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<abc@smtp-relay.brevo.com>'], 201),
        ]);
        $this->confirmed()->put('/admin/integrations/email', ['mailer' => 'brevo', 'brevo_key' => 'xkeysib-1234567890', 'from_address' => 'noreply@soldsolo.com.au', 'from_name' => 'SoldSolo'])
            ->assertSessionHasNoErrors();
        $this->assertSame('brevo', config('mail.default'));
        Mail::forgetMailers();

        $this->confirmed()->post('/admin/integrations/email/test')->assertSessionHas('status', 'Test passed. Sent a test email to srini@mcs.example. Check the inbox (and spam).');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.brevo.com/v3/smtp/email' && $r->hasHeader('api-key', 'xkeysib-1234567890')
            && $r['sender']['email'] === 'noreply@soldsolo.com.au' && $r['to'][0]['email'] === 'srini@mcs.example' && $r['subject'] === 'SoldSolo test email');
    }

    /** Sprint 53.2 (owner, 22 Dec 2026): on the test site the page showed the capture mailer, so Brevo could not be saved. */
    public function test_on_the_test_site_brevo_and_real_emails_are_set_on_the_page(): void
    {
        config(['soldly.demo.mailer' => 'log', 'mail.default' => 'demo']);
        $this->confirmed()->get('/admin/integrations/email')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('integration.fields.0.name', 'mailer')->where('integration.fields.0.value', 'log'));

        $this->confirmed()->put('/admin/integrations/email', ['mailer' => 'brevo', 'brevo_key' => 'xkeysib-1234567890', 'from_address' => 'noreply@soldsolo.com.au', 'from_name' => 'SoldSolo', 'demo_real_email' => 'yes'])
            ->assertSessionHasNoErrors();
        $this->assertSame('demo', config('mail.default')); // still captured on the test site
        $this->assertSame('brevo', config('soldly.demo.mailer'));
        $this->assertTrue(config('soldly.demo.real_email'));
        $this->assertSame('xkeysib-1234567890', config('mail.mailers.brevo.key'));
        $this->confirmed()->get('/admin/integrations/email')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('integration.fields.0.value', 'brevo')->where('integration.fields.8.name', 'demo_real_email')->where('integration.fields.8.value', 'yes'));
    }

    public function test_a_failed_test_shows_on_the_list(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'Key not found'], 401)]);
        $this->confirmed()->put('/admin/integrations/email', ['mailer' => 'brevo', 'brevo_key' => 'xkeysib-wrong-000000', 'from_address' => 'noreply@soldsolo.com.au']);
        $this->confirmed()->post('/admin/integrations/email/test')->assertSessionHas('status', fn ($s) => str_starts_with((string) $s, 'Test failed. Brevo did not accept the API key (401: Key not found)'));

        $this->actingAs($this->admin)->get('/admin/integrations')->assertInertia(fn (AssertableInertia $page) => $page->where('integrations.1.key', 'email')->where('integrations.1.status', 'failed'));
    }

    public function test_text_messages_and_address_lookup_tests(): void
    {
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/AC123.json' => Http::response(['status' => 'active', 'type' => 'Full']),
            '*/Messages.json' => Http::response(['sid' => 'SM1', 'status' => 'queued'], 201),
            'api.addressfinder.io/*' => Http::response(['completions' => [['full_address' => '1 George Street, SYDNEY NSW 2000']]]),
        ]);
        $this->confirmed()->put('/admin/integrations/sms', ['account_sid' => 'AC123', 'auth_token' => 'token-0000000000', 'sms_from' => '+61480000000']);
        $this->confirmed()->post('/admin/integrations/sms/test', ['mobile' => '0412 345 678'])->assertSessionHas('status', 'Test passed. Sent a test text to 0412 345 678.');

        $this->confirmed()->put('/admin/integrations/address', ['driver' => 'addressfinder', 'addressfinder_key' => 'AFKEY', 'addressfinder_secret' => 'AFSECRET-123456']);
        $this->confirmed()->post('/admin/integrations/address/test')->assertSessionHas('status', fn ($s) => str_contains((string) $s, '1 George Street, SYDNEY NSW 2000'));
    }

    /** Sprint 71.13: the Australian bundle for private numbers is set and checked on this page, not in the server file. */
    public function test_the_australian_bundle_is_saved_here_and_checked(): void
    {
        Http::fake([
            'api.twilio.com/2010-04-01/Accounts/AC123.json' => Http::response(['status' => 'active', 'type' => 'Full']),
            'numbers.twilio.com/v2/RegulatoryCompliance/Bundles/BU1' => Http::sequence()->push(['status' => 'pending-review'])->push(['status' => 'twilio-approved']),
            'api.twilio.com/2010-04-01/Accounts/AC123/Addresses/AD1.json' => Http::response(['sid' => 'AD1']),
        ]);
        $this->confirmed()->put('/admin/integrations/sms', ['account_sid' => 'AC123', 'auth_token' => 'token-0000000000', 'sms_from' => '+61480000000', 'bundle_sid' => 'BU1', 'address_sid' => 'AD1']);
        $this->assertSame('BU1', config('messaging.voice.bundle_sid'));
        $this->assertSame('AD1', config('messaging.voice.address_sid'));

        $this->confirmed()->post('/admin/integrations/sms/test')->assertSessionHas('status', fn ($s) => str_contains((string) $s, '"pending-review"'));
        $this->confirmed()->post('/admin/integrations/sms/test')->assertSessionHas('status', fn ($s) => str_contains((string) $s, 'bundle and address are approved'));
    }

    /** Sprint 71.13: in demo mode, reading the real Twilio account is allowed; sending stays captured. */
    public function test_demo_mode_reads_twilio_but_never_sends(): void
    {
        config(['messaging.twilio.account_sid' => 'AC123']);
        $this->assertTrue(Demo::mayReach('GET', 'api.twilio.com'));
        $this->assertTrue(Demo::mayReach('GET', 'numbers.twilio.com'));
        $this->assertFalse(Demo::mayReach('POST', 'api.twilio.com'));
        config(['messaging.twilio.account_sid' => 'ACdemo00000000000000000000000000']);
        $this->assertFalse(Demo::mayReach('GET', 'api.twilio.com'));
    }

    public function test_stripe_webhook_secrets_are_a_list_and_the_test_reads_the_account(): void
    {
        Http::fake(['api.stripe.com/v1/account' => Http::response(['id' => 'acct_1', 'settings' => ['dashboard' => ['display_name' => 'SoldSolo']]])]);
        $this->confirmed()->put('/admin/integrations/stripe', ['key' => 'pk_test_1', 'secret' => 'sk_test_1234567890', 'webhook_secrets' => 'whsec_a, whsec_b']);

        $this->assertSame(['whsec_a', 'whsec_b'], config('services.stripe.webhook_secrets'));
        $this->confirmed()->post('/admin/integrations/stripe/test')->assertSessionHas('status', 'Test passed. Connected to SoldSolo in test mode. 2 webhook secret(s) set.');
        $this->confirmed()->get('/admin/integrations/stripe')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('integration.status', 'connected')->where('integration.fields.2.masked', '•••• ec_b'));
    }

    public function test_server_only_settings_cannot_be_saved_and_services_without_a_test_say_so(): void
    {
        config(['soldly.backups.offsite_bucket' => 'soldsolo-backups']);
        IntegrationSettings::apply(app('config'));

        $this->confirmed()->get('/admin/integrations/backups')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('integration.status', 'server')->where('integration.has_test', false)
            ->where('integration.fields.0.readonly', true)->where('integration.fields.0.value', 'soldsolo-backups'));
        $this->confirmed()->put('/admin/integrations/backups', ['bucket' => 'something-else'])->assertSessionHas('status', 'Nothing changed.');
        $this->assertSame('soldsolo-backups', config('soldly.backups.offsite_bucket'));
        $this->confirmed()->post('/admin/integrations/backups/test')->assertNotFound();
    }

    public function test_abn_meta_turnstile_and_domain_tests(): void
    {
        Http::fake([
            'abr.business.gov.au/*' => Http::response('c({"Abn":"51824753556","EntityName":"AUSTRALIAN TAXATION OFFICE","Message":""})'),
            'graph.facebook.com/*' => Http::response(['access_token' => 'x|y']),
            'challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']]),
            'auth.domain.com.au/*' => Http::response(['access_token' => 'tok']),
        ]);
        $this->confirmed()->put('/admin/integrations/abr', ['guid' => 'guid-1234-5678']);
        $this->confirmed()->post('/admin/integrations/abr/test')->assertSessionHas('status', 'Test passed. The GUID works: ABN 51 824 753 556 is AUSTRALIAN TAXATION OFFICE.');
        $this->confirmed()->put('/admin/integrations/meta', ['app_id' => '123', 'app_secret' => 'meta-secret-123']);
        $this->confirmed()->post('/admin/integrations/meta/test')->assertSessionHas('status', 'Test passed. Meta accepted the App ID and secret.');
        $this->confirmed()->put('/admin/integrations/turnstile', ['site_key' => '0x4AAA', 'secret_key' => '0x4AAA-secret']);
        $this->confirmed()->post('/admin/integrations/turnstile/test')->assertSessionHas('status', 'Test passed. Cloudflare accepted the secret key. Forms now check for bots.');
        $this->confirmed()->put('/admin/integrations/domain_api', ['client_id' => 'client_1', 'client_secret' => 'secret-1234']);
        $this->confirmed()->post('/admin/integrations/domain_api/test')->assertSessionHas('status', 'Test passed. Domain accepted the client ID and secret.');
    }

    public function test_private_numbers_choose_twilio_or_plivo_and_test_both(): void
    {
        $this->confirmed()->get('/admin/integrations/private_numbers')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('integration.key', 'private_numbers'));
        config(['messaging.twilio.account_sid' => 'ACtest', 'messaging.twilio.auth_token' => 'tok', 'messaging.twilio.sms_from' => '+61400000001']);
        $this->confirmed()->put('/admin/integrations/private_numbers', ['provider' => 'plivo', 'twilio_shared' => '+61480000001', 'plivo_auth_id' => 'MATEST',
            'plivo_auth_token' => 'plivo-secret-123', 'plivo_app_id' => 'APP1', 'plivo_shared' => '+61480111222'])->assertSessionHasNoErrors();
        IntegrationSettings::apply(app('config'));
        $this->assertSame('plivo', config('messaging.voice.provider'));
        $this->assertSame('plivo-secret-123', config('messaging.plivo.auth_token'));
        config(['messaging.twilio.account_sid' => 'ACtest', 'messaging.twilio.auth_token' => 'tok']);

        Http::fake([
            'https://api.plivo.com/v1/Account/MATEST/' => Http::response(['name' => 'Soldly']),
            'https://api.plivo.com/v1/Account/MATEST/Application/APP1/' => Http::response(['app_name' => 'Soldly private numbers',
                'answer_url' => url('/webhooks/plivo/voice'), 'message_url' => url('/webhooks/plivo/messages')]),
            'https://api.plivo.com/v1/Account/MATEST/Number/61480111222/' => Http::response(['number' => '61480111222', 'application' => '/v1/Account/MATEST/Application/APP1/']),
            'https://api.twilio.com/2010-04-01/Accounts/ACtest.json' => Http::response(['friendly_name' => 'Soldly']),
            'https://api.twilio.com/2010-04-01/Accounts/ACtest/IncomingPhoneNumbers.json*' => Http::response(['incoming_phone_numbers' => [[
                'voice_url' => url('/webhooks/twilio/voice'), 'sms_url' => 'https://elsewhere.example/sms']]]),
        ]);
        $this->confirmed()->post('/admin/integrations/private_numbers/test')->assertSessionHas('status', fn ($s) => str_starts_with((string) $s, 'Test passed. New private numbers use Plivo.')
            && str_contains((string) $s, 'Plivo (on): all 5 checks passed.')
            && str_contains((string) $s, 'Twilio: Texts to the shared number: https://elsewhere.example/sms.'));

        // Switched to Twilio, the same wrong text address fails the test.
        $this->confirmed()->put('/admin/integrations/private_numbers', ['provider' => 'twilio', 'twilio_shared' => '+61480000001']);
        IntegrationSettings::apply(app('config'));
        config(['messaging.twilio.account_sid' => 'ACtest', 'messaging.twilio.auth_token' => 'tok']);
        $this->confirmed()->post('/admin/integrations/private_numbers/test')->assertSessionHas('status', fn ($s) => str_starts_with((string) $s, 'Test failed. New private numbers use Twilio.'));
    }
}
