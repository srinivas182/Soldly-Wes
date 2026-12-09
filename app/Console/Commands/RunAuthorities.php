<?php

namespace App\Console\Commands;

use App\Domain\Authorities\Authorities;
use Illuminate\Console\Command;

/** NSW authorities go for signing a business day after the guide; agents hear of authorities ending soon. */
class RunAuthorities extends Command
{
    protected $signature = 'soldly:authorities:run';

    protected $description = 'Send NSW authorities for signing after the guide, and remind agents of authorities ending';

    public function handle(Authorities $authorities): int
    {
        $this->info($authorities->tick().' authorities sent for signing.');

        return self::SUCCESS;
    }
}
