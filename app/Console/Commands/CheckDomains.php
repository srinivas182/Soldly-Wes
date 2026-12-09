<?php

namespace App\Console\Commands;

use App\Domain\Agency\Models\Agency;
use App\Domain\Messaging\EmailDomains;
use App\Domain\Storefront\Domains\OwnDomains;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Own domains (Sprint 12.4): new ones every few minutes for a week, live ones once a day; sending domains too. */
class CheckDomains extends Command
{
    protected $signature = 'soldly:domains:check';

    protected $description = 'Check agencies\' own storefront and sending domains';

    public function handle(OwnDomains $domains, EmailDomains $email): int
    {
        $count = $domains->checkDue();
        $due = DB::table('email_domains')->where(fn ($q) => $q->where('status', 'pending')->where('created_at', '>=', now()->subDays(3)))
            ->orWhere(fn ($q) => $q->where('status', '!=', 'pending')->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subDay())))
            ->pluck('agency_id');
        foreach ($due as $id) {
            if (($agency = Agency::query()->whereKey((int) $id)->first()) !== null) {
                $email->check($agency);
            }
        }
        $this->info("{$count} storefront domains and {$due->count()} sending domains checked.");

        return self::SUCCESS;
    }
}
