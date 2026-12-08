<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_reports_the_app_is_up(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_home_page_renders(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_app_is_named_soldly(): void
    {
        $this->assertSame('Soldly', config('app.name'));
    }
}
