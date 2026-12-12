<?php

use App\Providers\AppServiceProvider;
use App\Providers\DemoServiceProvider;
use App\Providers\IntegrationsServiceProvider;

return [
    IntegrationsServiceProvider::class, // first: settings saved in Admin › Integrations (Sprint 28.1)
    AppServiceProvider::class,
    DemoServiceProvider::class, // after the app's own bindings, so demo bindings win
];
