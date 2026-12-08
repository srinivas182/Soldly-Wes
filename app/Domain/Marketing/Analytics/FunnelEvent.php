<?php

namespace App\Domain\Marketing\Analytics;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $visitor
 * @property string $event
 * @property string $channel
 * @property string $site
 * @property int|null $storefront_id
 * @property string|null $referrer_host
 * @property string|null $utm_source
 * @property Carbon $created_at
 */
class FunnelEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
