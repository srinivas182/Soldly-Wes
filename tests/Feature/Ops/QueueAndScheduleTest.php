<?php

namespace Tests\Feature\Ops;

use App\Domain\Listing\Reels\MakeListingReel;
use App\Domain\Shared\Queue\RunsLong;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use ReflectionFunction;
use ReflectionProperty;
use Tests\TestCase;

/** Sprint 48.15: from the live error log (19 Dec 2026). */
class QueueAndScheduleTest extends TestCase
{
    public function test_scheduled_checks_never_hand_a_value_to_the_scheduler(): void
    {
        // A callback that returns false counts as failed: the hourly SRE health check logged an
        // error every hour just for saying "no alert needed".
        $callbacks = collect(app(Schedule::class)->events())->filter(fn ($e) => $e instanceof CallbackEvent);
        $this->assertNotEmpty($callbacks);

        foreach ($callbacks as $event) {
            $property = new ReflectionProperty(CallbackEvent::class, 'callback');
            $callback = $property->getValue($event);
            $this->assertInstanceOf(\Closure::class, $callback);
            $this->assertSame('void', (string) (new ReflectionFunction($callback))->getReturnType(), 'Scheduled callback '.$event->description.' must return nothing.');
        }
    }

    public function test_every_job_that_can_run_past_90_seconds_goes_on_the_long_queue(): void
    {
        $retryAfter = (int) config('queue.connections.redis-long.retry_after');
        $found = 0;
        foreach (File::allFiles(app_path()) as $file) {
            $code = $file->getContents();
            if (! preg_match('/public int \$timeout = (\d+);/', $code, $m) || (int) $m[1] <= 90) {
                continue;
            }
            $found++;
            $this->assertStringContainsString('RunsLong', $code, $file->getRelativePathname().' runs for '.$m[1].'s, so it needs the long queue.');
            $this->assertStringContainsString('$this->runLong();', $code, $file->getRelativePathname().' must call runLong() in its constructor.');
            $this->assertGreaterThan((int) $m[1], $retryAfter, 'The long queue must wait longer than the job may run.');
        }
        $this->assertGreaterThanOrEqual(9, $found);
    }

    public function test_long_jobs_use_the_long_connection_with_redis_and_stay_put_without(): void
    {
        config(['queue.long_connection' => 'redis-long']);
        $job = new MakeListingReel(1);
        $this->assertSame('redis-long', $job->connection);
        $this->assertSame('long', $job->queue);
        $this->assertContains(RunsLong::class, class_uses_recursive($job));

        config(['queue.long_connection' => null]);
        $this->assertNull((new MakeListingReel(1))->connection);
    }

    public function test_the_server_runs_a_worker_for_the_long_queue(): void
    {
        $this->assertStringContainsString('command: queue-long', (string) file_get_contents(base_path('deploy/docker/compose.yml')));
        $this->assertStringContainsString('command: queue-long', (string) file_get_contents(base_path('deploy/cell/compose.node.yml')));
        $this->assertStringContainsString('queue:work redis-long --queue=long', (string) file_get_contents(base_path('deploy/docker/entrypoint.sh')));
    }
}
