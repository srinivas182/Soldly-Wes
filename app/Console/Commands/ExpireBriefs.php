<?php

namespace App\Console\Commands;

use App\Domain\Buyer\Briefs;
use Illuminate\Console\Command;

/** Briefs past 90 days expire; expired briefs are deleted six months later. */
class ExpireBriefs extends Command
{
    protected $signature = 'soldly:briefs:expire';

    protected $description = 'Expire buyer briefs after 90 days and delete them six months later';

    public function handle(Briefs $briefs): int
    {
        $result = $briefs->expire();
        $this->info("{$result['expired']} briefs expired, {$result['deleted']} deleted.");

        return self::SUCCESS;
    }
}
