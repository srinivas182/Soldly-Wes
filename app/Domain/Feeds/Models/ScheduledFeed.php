<?php

namespace App\Domain\Feeds\Models;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A scheduled feed (Sprint 13.3): a complete file of an agency's listings, made on a schedule
 * and pulled from a private address or uploaded by SFTP or FTPS.
 *
 * @property int $id
 * @property int $agency_id
 * @property string $name
 * @property string $format reaxml, juwai or json
 * @property array{statuses?: list<string>, categories?: list<string>, office_ids?: list<int>, include_sold?: bool, established?: bool} $filters
 * @property string $schedule every15, hourly or daily
 * @property string $delivery pull, sftp or ftps
 * @property array{host?: string, port?: int, username?: string, password?: string, directory?: string, zip_images?: bool}|null $settings
 * @property string $pull_token
 * @property string $status active, paused or failing
 * @property int $failures
 * @property string|null $latest_path
 * @property Carbon|null $last_run_at
 * @property Carbon|null $next_run_at
 * @property int|null $created_by
 * @property-read Agency|null $agency
 */
class ScheduledFeed extends Model
{
    public const FORMATS = ['reaxml' => 'REAXML', 'juwai' => 'Juwai XML', 'json' => 'JSON (API v2 listings)', 'kyero' => 'Kyero XML'];

    /** @return array<string, string> every format, with the overseas portals set up in config/feeds.php (Sprint 18.5) */
    public static function formats(): array
    {
        $out = self::FORMATS;
        foreach ((array) config('feeds.overseas') as $key => $profile) {
            $out[(string) $key] = (string) ($profile['name'] ?? $key).' XML';
        }

        return $out;
    }

    /** Formats for overseas buyers: homes for sale only, and the foreign-buyer rule applies. */
    public static function overseas(string $format): bool
    {
        return in_array($format, ['juwai', 'kyero'], true) || array_key_exists($format, (array) config('feeds.overseas'));
    }

    public const SCHEDULES = ['every15' => 15, 'hourly' => 60, 'daily' => 1440];

    protected $fillable = ['agency_id', 'name', 'format', 'filters', 'schedule', 'delivery', 'settings', 'pull_token', 'status', 'failures', 'latest_path', 'last_run_at', 'next_run_at', 'created_by'];

    protected $hidden = ['settings'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'settings' => 'encrypted:array', 'last_run_at' => 'datetime', 'next_run_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /**
     * @return HasMany<ScheduledFeedRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(ScheduledFeedRun::class);
    }

    public function extension(): string
    {
        return $this->format === 'json' ? 'json' : 'xml';
    }
}
