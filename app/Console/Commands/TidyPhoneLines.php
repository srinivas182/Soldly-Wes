<?php

namespace App\Console\Commands;

use App\Domain\Voice\PhoneLines;
use Illuminate\Console\Command;

/** Sprint 16.2: closes the lines of homes no longer for sale, and gives numbers back after 30 days. */
class TidyPhoneLines extends Command
{
    protected $signature = 'soldly:phone-lines:tidy';

    protected $description = 'Close and release phone lines of listings no longer for sale';

    public function handle(PhoneLines $lines): int
    {
        $this->info($lines->tidy().' phone lines updated.');

        return self::SUCCESS;
    }
}
