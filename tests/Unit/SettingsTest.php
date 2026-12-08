<?php

namespace Tests\Unit;

use App\Domain\Shared\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_come_from_config_and_saved_values_win(): void
    {
        $settings = app(Settings::class);
        $this->assertSame(0.025, $settings->float('savings.commission_rate'));

        $settings->set('savings.commission_rate', 0.02);
        $this->assertSame(0.02, app(Settings::class)->float('savings.commission_rate'));
        $this->assertDatabaseHas('platform_settings', ['key' => 'savings.commission_rate']);
    }

    public function test_unknown_settings_use_the_given_default(): void
    {
        $this->assertSame('x', app(Settings::class)->get('nope.nothing', 'x'));
        $this->assertSame('', app(Settings::class)->string('nope.nothing'));
    }
}
