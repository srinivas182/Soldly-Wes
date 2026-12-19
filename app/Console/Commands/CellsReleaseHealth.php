<?php

namespace App\Console\Commands;

use App\Domain\Cells\Release\ReleaseGate;
use Illuminate\Console\Command;

/**
 * Sprint 49.6: the health gate for release waves, run on a cell's node by deploy/cell/release-waves.sh.
 * Exits 0 when the cell passes, 1 when it does not (with the reasons).
 */
class CellsReleaseHealth extends Command
{
    protected $signature = 'soldly:cells:release-health {--minutes=10 : How far back to look} {--json : Print the figures as JSON}';

    protected $description = 'Check this cell against the release health gate (errors, page times, failed jobs)';

    public function handle(ReleaseGate $gate): int
    {
        $result = $gate->check(max(1, min(120, (int) $this->option('minutes'))));
        if ($this->option('json')) {
            $this->line((string) json_encode($result));
        } else {
            $f = $result['figures'];
            $this->line(sprintf('Last %d minutes: %d requests, %d errors (%.2f%%), 95%% of pages under %s, %d failed jobs.',
                $f['minutes'], $f['requests'], $f['errors'], $f['error_rate'] * 100, $f['p95_ms'] === null ? '–' : $f['p95_ms'].' ms', $f['failed_jobs']));
            $result['passed'] ? $this->info('Passed the health gate.') : $this->error('Failed the health gate: '.implode('; ', $result['reasons']).'.');
        }

        return $result['passed'] ? self::SUCCESS : self::FAILURE;
    }
}
