<?php

namespace App\Domain\Integrations\Tests;

use App\Models\User;

/** "Test connection" for one integration (Sprint 28.1): a small real call, answered in plain words. */
interface IntegrationTest
{
    /**
     * @param  array<string, string>  $input  the optional test input, e.g. a mobile number
     * @return array{ok: bool, message: string}
     */
    public function run(array $input, User $by): array;
}
