<?php

namespace App\Domain\Developer\Models;

use App\Domain\Api\ApiScopes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An app on the developer portal: a sandbox client and a live client, the scopes it asks
 * agencies for, where agencies are sent back after approving, and where webhooks go.
 *
 * @property int $id
 * @property int $developer_id
 * @property string $name
 * @property string $description
 * @property string|null $website
 * @property list<string> $scopes
 * @property list<string> $redirect_uris
 * @property string $review_status
 * @property string|null $review_note
 * @property Carbon|null $reviewed_at
 * @property string|null $webhook_url
 * @property list<string>|null $webhook_events
 * @property string $webhook_secret
 * @property string $inbox_token
 * @property Carbon|null $suspended_at
 * @property string|null $suspended_reason
 * @property Carbon|null $created_at
 * @property-read Developer|null $developer
 */
class DeveloperApp extends Model
{
    protected $fillable = ['developer_id', 'name', 'description', 'website', 'scopes', 'redirect_uris', 'review_status', 'review_note', 'reviewed_at',
        'webhook_url', 'webhook_events', 'webhook_secret', 'inbox_token', 'suspended_at', 'suspended_reason'];

    protected $hidden = ['webhook_secret'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'redirect_uris' => 'array', 'webhook_events' => 'array', 'webhook_secret' => 'encrypted', 'reviewed_at' => 'datetime', 'suspended_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Developer, $this>
     */
    public function developer(): BelongsTo
    {
        return $this->belongsTo(Developer::class);
    }

    /**
     * @return HasMany<AppClient, $this>
     */
    public function clients(): HasMany
    {
        return $this->hasMany(AppClient::class);
    }

    /** Asks for buyers' or contacts' details, so SoldSolo reviews it before agencies can approve it. */
    public function needsReview(): bool
    {
        return array_intersect($this->scopes, ApiScopes::PERSONAL) !== [];
    }

    /** Agencies can approve it now: not suspended, and reviewed if it needs to be. */
    public function canConnect(): bool
    {
        return $this->suspended_at === null && (! $this->needsReview() || $this->review_status === 'approved');
    }
}
