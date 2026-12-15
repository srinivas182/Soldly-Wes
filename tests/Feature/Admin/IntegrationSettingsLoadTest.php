<?php

namespace Tests\Feature\Admin;

use App\Domain\Integrations\IntegrationSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Hotfix (15 Dec 2026): one unreadable saved integration must not hide every other one. */
class IntegrationSettingsLoadTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): self
    {
        $this->withoutMiddleware(ThrottleRequests::class);

        return $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create())->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_an_unreadable_row_is_skipped_and_flagged_and_the_ai_key_still_applies(): void
    {
        config(['inertia.ssr.enabled' => false]);
        Http::fake(['*' => Http::response(['content' => [['type' => 'text', 'text' => 'It works']], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]])]);
        // Saved long ago with a different APP_KEY.
        DB::table('integration_settings')->insert(['key' => 'sms', 'values' => 'eyJpdiI6ImJhZCIsInZhbHVlIjoiYmFkIn0=', 'created_at' => now(), 'updated_at' => now()]);

        $this->admin()->put('/admin/integrations/ai', ['driver' => 'anthropic', 'anthropic_key' => 'sk-ant-test-1234567890'])->assertSessionHasNoErrors();

        // A fresh request: settings are read from the store again.
        Cache::flush();
        IntegrationSettings::apply(app('config'));
        $this->assertSame('anthropic', config('ai.driver'));
        $this->assertTrue(app(IntegrationSettings::class)->unreadable('sms'));
        $this->assertFalse(app(IntegrationSettings::class)->unreadable('ai'));

        $this->admin()->post('/admin/integrations/ai/test')->assertSessionHas('status', fn (string $s) => str_starts_with($s, 'Test passed.'));
        $this->admin()->get('/admin/integrations/sms')->assertInertia(fn (AssertableInertia $page) => $page->where('integration.unreadable', true));

        // Saving the unreadable one again replaces it.
        $this->admin()->put('/admin/integrations/sms', ['account_sid' => 'AC123', 'auth_token' => 'tok', 'sms_from' => '+61400000000'])->assertRedirect()->assertSessionHas('status');
        Cache::flush();
        IntegrationSettings::apply(app('config'));
        $this->assertFalse(app(IntegrationSettings::class)->unreadable('sms'));
    }

    public function test_the_ai_test_says_exactly_what_is_missing(): void
    {
        config(['ai.driver' => 'none']);
        $this->admin()->post('/admin/integrations/ai/test')->assertSessionHas('status', fn (string $s) => str_contains($s, 'The provider in use is "none"'));
        config(['ai.driver' => 'anthropic', 'ai.anthropic.key' => null]);
        $this->admin()->post('/admin/integrations/ai/test')->assertSessionHas('status', fn (string $s) => str_contains($s, "Claude API key isn't set"));
    }
}
