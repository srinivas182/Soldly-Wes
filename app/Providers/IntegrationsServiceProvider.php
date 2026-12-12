<?php

namespace App\Providers;

use App\Domain\Integrations\IntegrationSettings;
use Illuminate\Support\ServiceProvider;

/**
 * Lays the settings saved in Admin › Integrations over the .env values (Sprint 28.1). Registered
 * first, so every other provider (the AI client, mail, demo mode) sees the result.
 */
class IntegrationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        IntegrationSettings::apply($this->app->make('config'));
    }
}
