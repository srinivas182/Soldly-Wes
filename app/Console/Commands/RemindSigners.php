<?php

namespace App\Console\Commands;

use App\Domain\Esign\Envelopes;
use Illuminate\Console\Command;

/** Reminds signers whose turn it is and who haven't signed after a couple of days. */
class RemindSigners extends Command
{
    protected $signature = 'soldly:esign:remind';

    protected $description = 'Remind signers who have not signed yet';

    public function handle(Envelopes $envelopes): int
    {
        $this->info($envelopes->remindDue().' signers reminded.');

        return self::SUCCESS;
    }
}
