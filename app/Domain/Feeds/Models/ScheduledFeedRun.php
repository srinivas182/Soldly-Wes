<?php

namespace App\Domain\Feeds\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One run of a scheduled feed: what went, what was left out and why, and what the receiving
 * server said.
 *
 * @property int $id
 * @property int $scheduled_feed_id
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 * @property int $listings
 * @property int $changed
 * @property list<array{listing: string, address: string, problems: list<string>}>|null $problems
 * @property string $result
 * @property string|null $message
 * @property int $bytes
 */
class ScheduledFeedRun extends Model
{
    public $timestamps = false;

    protected $fillable = ['scheduled_feed_id', 'started_at', 'finished_at', 'listings', 'changed', 'problems', 'result', 'message', 'bytes'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'problems' => 'array'];
    }
}
