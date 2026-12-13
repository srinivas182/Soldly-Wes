<?php

namespace App\Domain\Network\Models;

use App\Domain\Agency\Jobs\SyncBilledAgents;
use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * An agent's own website under their network's brand (Sprint 18.2).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property string $slug
 * @property bool $published
 * @property string|null $headline
 * @property string|null $bio
 * @property list<string>|null $areas
 * @property list<string>|null $languages
 * @property string|null $accent_color
 * @property string|null $hero_path
 * @property string|null $video_url
 * @property string|null $domain
 * @property string|null $pending_domain
 * @property string|null $domain_token
 * @property string|null $domain_status
 * @property Carbon|null $domain_checked_at
 * @property string|null $domain_error
 * @property Carbon|null $updated_at
 * @property-read Agency $agency
 * @property-read User $user
 */
class AgentSite extends Model
{
    protected $fillable = ['agency_id', 'user_id', 'slug', 'published', 'headline', 'bio', 'areas', 'languages', 'accent_color', 'video_url'];

    protected function casts(): array
    {
        return ['published' => 'boolean', 'areas' => 'array', 'languages' => 'array', 'domain_checked_at' => 'datetime'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function path(): string
    {
        return '/agents/'.$this->slug;
    }

    public function heroUrl(): ?string
    {
        return $this->hero_path !== null ? Storage::disk('public')->url($this->hero_path) : null;
    }

    /** Switching an agent's website on or off changes what the agency is billed (Sprint 30.1). */
    protected static function booted(): void
    {
        static::saved(function (self $site): void {
            if (($site->wasRecentlyCreated && $site->published) || $site->wasChanged('published')) {
                SyncBilledAgents::dispatch((int) $site->agency_id)->afterCommit();
            }
        });
        static::deleted(fn (self $site) => SyncBilledAgents::dispatch((int) $site->agency_id)->afterCommit());
    }
}
