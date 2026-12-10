<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        if (getenv('CI_TRACE') === '1') { // DEBUG: to be reverted
            file_put_contents('/tmp/pt-'.(getenv('TEST_TOKEN') ?: '0').'.log', static::class.'::'.$this->name().' '.date('H:i:s')."\n", FILE_APPEND);
        }
        parent::setUp();

        // Backend tests must not depend on a compiled Vite manifest.
        $this->withoutVite();
    }
}
