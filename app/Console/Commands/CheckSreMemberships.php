<?php

namespace App\Console\Commands;

use App\Domain\Sre\SreMemberships;
use Illuminate\Console\Command;

/** Daily: confirm each linked socialrealestate.ai account's plan, and apply or end member benefits. */
class CheckSreMemberships extends Command
{
    protected $signature = 'soldly:sre:check';

    protected $description = 'Check socialrealestate.ai plans for linked accounts';

    public function handle(SreMemberships $memberships): int
    {
        $this->info($memberships->refreshAll().' memberships changed.');

        return self::SUCCESS;
    }
}
