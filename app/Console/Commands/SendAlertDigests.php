<?php

namespace App\Console\Commands;

use App\Domain\Buyer\Alerts;
use Illuminate\Console\Command;

/** Sends the daily or weekly digests of new homes for saved searches. */
class SendAlertDigests extends Command
{
    protected $signature = 'soldly:alerts:digest {frequency : daily or weekly}';

    protected $description = 'Send daily or weekly buyer alert digests';

    public function handle(Alerts $alerts): int
    {
        $frequency = (string) $this->argument('frequency');
        if (! in_array($frequency, ['daily', 'weekly'], true)) {
            $this->error('Use daily or weekly.');

            return self::INVALID;
        }
        $this->info($alerts->digest($frequency).' digests sent.');

        return self::SUCCESS;
    }
}
