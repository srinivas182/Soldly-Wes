<?php

namespace App\Console\Commands;

use App\Domain\Agency\Models\Agency;
use App\Domain\Recognition\Recognitions;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Writes the 15-day recognition on the 1st and the 16th (Sprint 42.7). Safe to run more than once. */
class RecognitionPrepareCommand extends Command
{
    protected $signature = 'soldly:recognition:prepare {--date= : Pretend today is this date (YYYY-MM-DD), Sydney time}';

    protected $description = 'Prepare the fortnightly recognition for agencies and agents';

    public function handle(Recognitions $recognitions): int
    {
        $today = $this->option('date') ? Carbon::parse((string) $this->option('date'), Recognitions::TZ) : null;
        $period = $recognitions->endedToday($today);
        if ($period === null) {
            $this->info('No period ended today.');

            return self::SUCCESS;
        }
        [$agencies, $agents] = [0, 0];
        Agency::query()->where('recognition_on', true)->orderBy('id')->each(function (Agency $agency) use ($recognitions, $period, &$agencies, &$agents): void {
            $done = $recognitions->prepare($agency, $period[0], $period[1]);
            $agencies += $done['agency'] ? 1 : 0;
            $agents += $done['agents'];
        });
        $this->info("Agency notes: {$agencies}, agent drafts: {$agents}.");

        return self::SUCCESS;
    }
}
