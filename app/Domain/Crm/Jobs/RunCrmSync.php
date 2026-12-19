<?php

namespace App\Domain\Crm\Jobs;

use App\Domain\Crm\Connectors\CrmRejected;
use App\Domain\Crm\Connectors\CrmUnavailable;
use App\Domain\Crm\CrmConnections;
use App\Domain\Crm\CrmSync;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Shared\Queue\RunsLong;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

/**
 * Preview, first sync or a routine check for changes (Sprint 14.1). If the CRM's limits or an
 * outage stop it, it saves its place and the next run carries on.
 */
class RunCrmSync implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RunsLong, SerializesModels;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public readonly int $connectionId, public readonly string $mode)
    {
        $this->runLong();
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("crm-{$this->connectionId}"))->dontRelease()->expireAfter(1200)];
    }

    public function handle(CrmConnections $connections, CrmSync $sync): void
    {
        $c = CrmConnection::query()->find($this->connectionId);
        if ($c === null || in_array($c->status, ['disconnected', 'paused'], true)) {
            return;
        }
        try {
            match ($this->mode) {
                'preview' => $connections->runPreview($c),
                'first' => $connections->runFirst($c),
                default => $sync->pull($c),
            };
        } catch (CrmUnavailable $e) {
            $sync->failing($c, $e->getMessage());
        } catch (CrmRejected $e) {
            $sync->failing($c, $e->getMessage());
            if ($this->mode === 'preview') {
                $c->forceFill(['status' => 'setup'])->save();
            }
        }
    }
}
