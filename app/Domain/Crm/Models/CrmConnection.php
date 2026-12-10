<?php

namespace App\Domain\Crm\Models;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An agency's link to its own CRM (Sprint 14).
 *
 * @property int $id
 * @property string $uuid
 * @property int $agency_id
 * @property int|null $office_id
 * @property string $crm
 * @property string $status
 * @property array<string, mixed>|null $credentials
 * @property string|null $account_name
 * @property string|null $remote_account_id
 * @property list<string>|null $scopes
 * @property array<string, string>|null $directions
 * @property string|null $cursor
 * @property string|null $webhook_secret
 * @property array<string, mixed>|null $preview
 * @property array<string, mixed>|null $progress
 * @property Carbon|null $first_sync_at
 * @property Carbon|null $undo_until
 * @property Carbon|null $last_success_at
 * @property Carbon|null $failing_since
 * @property string|null $last_error
 * @property Carbon|null $alerted_at
 * @property int|null $connected_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class CrmConnection extends Model
{
    /** Record types and the way each syncs unless the agency changes it (decision 1). */
    public const DEFAULT_DIRECTIONS = [
        'contact' => 'both',
        'listing' => 'to_crm',
        'deal' => 'both',
        'note' => 'both',
        'activity' => 'to_crm', // enquiries, inspection attendees, offers, sale dates: always into the CRM
        'task' => 'both',
    ];

    public const LIVE = ['active', 'syncing', 'failing'];

    protected $fillable = ['uuid', 'agency_id', 'office_id', 'crm', 'status', 'credentials', 'account_name', 'remote_account_id', 'scopes', 'directions', 'cursor', 'webhook_secret',
        'preview', 'progress', 'first_sync_at', 'undo_until', 'last_success_at', 'failing_since', 'last_error', 'alerted_at', 'connected_by'];

    protected $hidden = ['credentials', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array', 'scopes' => 'array', 'directions' => 'array', 'preview' => 'array', 'progress' => 'array',
            'first_sync_at' => 'datetime', 'undo_until' => 'datetime', 'last_success_at' => 'datetime', 'failing_since' => 'datetime', 'alerted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CrmConnection $c): void {
            $c->uuid ??= (string) Str::uuid();
        });
    }

    /** both, to_crm, from_crm or off. */
    public function direction(string $type): string
    {
        return (string) ($this->directions[$type] ?? self::DEFAULT_DIRECTIONS[$type] ?? 'off');
    }

    public function sendsOut(string $type): bool
    {
        return in_array($this->direction($type), ['both', 'to_crm'], true);
    }

    public function takesIn(string $type): bool
    {
        return in_array($this->direction($type), ['both', 'from_crm'], true);
    }

    public function isLive(): bool
    {
        return in_array($this->status, self::LIVE, true);
    }

    public function credential(string $key): string
    {
        return (string) ($this->credentials[$key] ?? '');
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return HasMany<CrmLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(CrmLink::class);
    }

    /** @return HasMany<CrmUserLink, $this> */
    public function userLinks(): HasMany
    {
        return $this->hasMany(CrmUserLink::class);
    }

    /** @return HasMany<CrmChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(CrmChange::class);
    }
}
