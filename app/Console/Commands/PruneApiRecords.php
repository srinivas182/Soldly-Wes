<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Listings API housekeeping: expired tokens, and call logs older than 30 days. */
class PruneApiRecords extends Command
{
    protected $signature = 'soldly:api:prune';

    protected $description = 'Delete expired API tokens and API call logs older than 30 days';

    public function handle(): int
    {
        $tokens = DB::table('api_tokens')->where('expires_at', '<', now())->delete();
        $logs = DB::table('api_request_logs')->where('created_at', '<', now()->subDays(30))->delete();
        $this->info("Deleted {$tokens} expired tokens and {$logs} old call logs.");

        return self::SUCCESS;
    }
}
