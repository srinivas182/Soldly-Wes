<?php

namespace App\Domain\Storefront\Domains;

use App\Domain\Storefront\Models\Storefront;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One host of an agency's own domain (the bare domain or www), Sprint 12.4.
 *
 * @property int $id
 * @property int $storefront_id
 * @property string $host
 * @property string $kind bare or www
 * @property string $token
 * @property string $status waiting, active or failing
 * @property bool $dns_ok
 * @property Carbon|null $last_checked_at
 * @property string|null $last_error
 * @property Carbon|null $activated_at
 * @property Carbon|null $failing_since
 * @property Carbon|null $created_at
 */
class StorefrontDomain extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'waiting', 'dns_ok' => false];

    protected function casts(): array
    {
        return ['dns_ok' => 'boolean', 'last_checked_at' => 'datetime', 'activated_at' => 'datetime', 'failing_since' => 'datetime'];
    }

    /**
     * @return BelongsTo<Storefront, $this>
     */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }
}
