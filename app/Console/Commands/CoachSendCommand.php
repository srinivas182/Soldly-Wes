<?php

namespace App\Console\Commands;

use App\Domain\Coach\CoachSender;
use Illuminate\Console\Command;

/** Morning tips and evening cheers to phones (Sprint 42.6). Scheduled every 15 minutes. */
class CoachSendCommand extends Command
{
    protected $signature = 'soldly:coach:send';

    protected $description = 'Send the daily coach tips and cheers that are due';

    public function handle(CoachSender $sender): int
    {
        $sent = $sender->run();
        $this->info("Tips sent: {$sent['tips']}, cheers sent: {$sent['cheers']}.");

        return self::SUCCESS;
    }
}
