<?php

namespace App\Domain\Api\Models;

use App\Domain\Agency\Models\Agency;
use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Syndication\Models\Portal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A partner allowed to use the Listings API: approved by an agency for its own listings, or a
 * platform partner such as socialrealestate.ai (agency_id null).
 *
 * @property int $id
 * @property int|null $agency_id
 * @property int|null $portal_id
 * @property int|null $developer_app_id
 * @property int|null $granted_by
 * @property string $api_version the webhook payloads it gets: v1 or v2 (Sprint 13.2)
 * @property Carbon|null $granted_at
 * @property string $name
 * @property string $client_id
 * @property string $secret_hash
 * @property list<string> $scopes
 * @property string $status
 * @property int|null $created_by
 * @property Carbon|null $last_used_at
 * @property Carbon|null $created_at
 * @property-read Agency|null $agency
 * @property-read Portal|null $portal
 */
class ApiClient extends Model
{
    protected $fillable = ['agency_id', 'portal_id', 'developer_app_id', 'name', 'client_id', 'secret_hash', 'scopes', 'status', 'created_by', 'last_used_at', 'api_version'];

    protected $hidden = ['secret_hash'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'last_used_at' => 'datetime', 'granted_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /**
     * @return BelongsTo<Portal, $this>
     */
    public function portal(): BelongsTo
    {
        return $this->belongsTo(Portal::class);
    }

    /**
     * @return BelongsTo<DeveloperApp, $this>
     */
    public function developerApp(): BelongsTo
    {
        return $this->belongsTo(DeveloperApp::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
