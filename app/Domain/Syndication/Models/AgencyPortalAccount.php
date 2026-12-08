<?php

namespace App\Domain\Syndication\Models;

use App\Domain\Shared\Audit\Auditable;
use App\Domain\Shared\Tenancy\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An agency's account on a portal. Credentials are encrypted and never sent to the browser.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $portal_id
 * @property array<string, mixed>|null $credentials
 * @property string|null $portal_agency_id
 * @property string $status
 * @property string|null $last_error
 * @property Carbon|null $connected_at
 * @property Carbon|null $last_synced_at
 */
class AgencyPortalAccount extends Model
{
    use Auditable, BelongsToAgency;

    protected $fillable = ['agency_id', 'portal_id', 'credentials', 'portal_agency_id', 'status', 'last_error', 'connected_at', 'last_synced_at'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'connected_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Portal, $this>
     */
    public function portal(): BelongsTo
    {
        return $this->belongsTo(Portal::class);
    }
}
