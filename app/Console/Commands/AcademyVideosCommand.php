<?php

namespace App\Console\Commands;

use App\Domain\Academy\Video\LessonVideos;
use Illuminate\Console\Command;

/** Collects finished HeyGen videos into our storage (Sprint 42.4). Scheduled every two minutes. */
class AcademyVideosCommand extends Command
{
    protected $signature = 'soldly:academy:videos';

    protected $description = 'Copy finished Academy presenter videos from HeyGen into storage';

    public function handle(LessonVideos $videos): int
    {
        $this->info('Videos finished: '.$videos->poll());

        return self::SUCCESS;
    }
}
