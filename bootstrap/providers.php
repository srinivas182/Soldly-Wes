<?php

use App\Providers\AppServiceProvider;
use App\Providers\DemoServiceProvider;

return [
    AppServiceProvider::class,
    DemoServiceProvider::class, // after the app's own bindings, so demo bindings win
];
