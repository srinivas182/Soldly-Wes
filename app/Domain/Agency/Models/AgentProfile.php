<?php

namespace App\Domain\Agency\Models;

use App\Domain\Shared\Audit\Auditable;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Shared\Tenancy\BelongsToAgency;
use App\Domain\Sre\Jobs\SyncSreProfile;
use App\Domain\Sre\SreMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An agent's public profile at one agency (shown on the storefront and on listings).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property int|null $office_id
 * @property string $slug
 * @property string|null $title
 * @property string|null $bio
 * @property string|null $phone
 * @property string|null $photo_path
 * @property string|null $pending_photo_path waiting for a principal's approval (Sprint 12.1)
 * @property Carbon|null $photo_approved_at
 * @property string|null $tagline
 * @property string|null $licence_number
 * @property string|null $licence_state
 * @property Carbon|null $licence_expires_at
 * @property string|null $rea_agent_id
 * @property string|null $domain_agent_id
 * @property bool $show_on_storefront
 * @property list<array{name: string, price: string, includes: list<string>}>|null $services shown to verified sellers (Sprint 35.6)
 * @property string|null $services_note
 * @property Carbon|null $services_updated_at
 * @property bool $marketplace does Get Help tasks (Sprint 10)
 * @property int $position
 */
class AgentProfile extends Model
{
    use Auditable, BelongsToAgency;

    protected $fillable = [
        'agency_id', 'user_id', 'office_id', 'slug', 'title', 'bio', 'phone', 'photo_path',
        'licence_number', 'licence_state', 'licence_expires_at', 'rea_agent_id', 'domain_agent_id',
        'show_on_storefront', 'position', 'marketplace', 'services', 'services_note', 'services_updated_at',
    ];

    protected static function booted(): void
    {
        // Partners showing the agency's team hear about changes to public details (Sprint 13.2).
        static::saved(function (AgentProfile $profile): void {
            if ($profile->wasRecentlyCreated || $profile->wasChanged(['title', 'bio', 'phone', 'photo_path', 'office_id', 'slug', 'show_on_storefront', 'licence_number'])) {
                app(Outbox::class)->record('agent', $profile->id, 'agent.updated', [], $profile->agency_id);
            }
            // The agent's own socialrealestate.ai profile stays in step (Sprint 31.3).
            if (! $profile->wasRecentlyCreated && $profile->wasChanged(['phone', 'photo_path', 'licence_number', 'licence_state'])
                && SreMembership::query()->where('user_id', $profile->user_id)->where('created_by_soldly', true)->exists()) {
                SyncSreProfile::dispatch($profile->user_id)->afterCommit();
            }
        });
    }

    protected function casts(): array
    {
        return ['licence_expires_at' => 'date', 'photo_approved_at' => 'datetime', 'show_on_storefront' => 'boolean', 'position' => 'integer', 'marketplace' => 'boolean', 'services' => 'array', 'services_updated_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Office, $this>
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /** Licence expires within the given number of days (or has already expired). */
    public function licenceExpiresWithin(int $days): bool
    {
        return $this->licence_expires_at !== null && $this->licence_expires_at->lte(now()->addDays($days));
    }
}
