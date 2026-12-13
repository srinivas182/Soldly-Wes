<?php

namespace App\Domain\Site\Requests;

use App\Domain\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A website change HQ built for one agency and offers to every agency for a one-off price (Sprint 30.4).
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $summary
 * @property int $price_cents GST inclusive
 * @property bool $active
 * @property int|null $made_from_request_id
 */
class WebsiteAddon extends Model
{
    use Auditable;

    protected $fillable = ['slug', 'name', 'summary', 'price_cents', 'active', 'made_from_request_id'];

    protected function casts(): array
    {
        return ['price_cents' => 'integer', 'active' => 'boolean'];
    }

    /**
     * @param  Builder<WebsiteAddon>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }
}
