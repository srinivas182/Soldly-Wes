<?php

namespace App\Console\Commands;

use App\Domain\Agency\Models\Agency;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Crm\Connectors\CrmConnectors;
use App\Domain\Crm\Jobs\RunCrmSync;
use App\Domain\Crm\Models\CrmChange;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Crm\Notifications\CrmFailing;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Every 5 minutes (Sprint 14.1): carries on first syncs, asks CRMs without webhooks for their
 * changes (hourly for CRMs that have webhooks, as a safety net), emails principals once when a CRM
 * has been failing for an hour, and drops sync log lines older than 12 months.
 */
class RunCrmSyncs extends Command
{
    protected $signature = 'soldly:crm:sync';

    protected $description = 'Sync agencies with their CRMs and report problems';

    public function handle(CrmConnectors $connectors): int
    {
        $queued = 0;
        foreach (CrmConnection::query()->whereIn('status', ['syncing', 'active', 'failing'])->get() as $c) {
            if (! app(AgentTools::class)->planDefault($c->agency_id, 'crm')) {
                continue; // CRM sync isn't on this agency's plan (Sprint 38.2); it picks up again if it comes back
            }
            if ($c->status === 'syncing') {
                RunCrmSync::dispatch($c->id, 'first');
                $queued++;

                continue;
            }
            $hourly = $connectors->for($c->crm)->pushesChanges();
            $last = $c->cursor !== null ? Carbon::parse($c->cursor) : null;
            if ($last === null || $last->lte(now()->subMinutes($hourly ? 60 : 5))) {
                RunCrmSync::dispatch($c->id, 'poll');
                $queued++;
            }
        }
        foreach (CrmConnection::query()->whereNotNull('failing_since')->where('failing_since', '<=', now()->subHour())->whereNull('alerted_at')->get() as $c) {
            $agency = Agency::query()->find($c->agency_id);
            if ($agency !== null) {
                Notification::send($agency->principals(), new CrmFailing($connectors->for($c->crm)->label(), (string) $c->last_error));
            }
            $c->forceFill(['alerted_at' => now()])->save();
        }
        CrmChange::query()->where('created_at', '<', now()->subMonths(12))->delete();
        $this->info("Queued {$queued} CRM syncs.");

        return self::SUCCESS;
    }
}
