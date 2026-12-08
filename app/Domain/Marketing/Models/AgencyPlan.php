<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A subscription plan an agency buys to run its own branded private-sale service.
 * Every plan includes unlimited sellers. Checkout and trials are added in Sprint 2.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $summary
 * @property int $monthly_price_cents GST inclusive
 * @property int $yearly_price_cents GST inclusive
 * @property int $trial_days
 * @property int|null $max_offices null means unlimited
 * @property int|null $max_members null means unlimited
 * @property list<string> $features
 * @property bool $highlighted
 * @property int $sort_order
 * @property bool $active
 */
class AgencyPlan extends Model
{
    use Auditable;

    protected $fillable = [
        'slug', 'name', 'summary', 'monthly_price_cents', 'yearly_price_cents', 'trial_days',
        'max_offices', 'max_members', 'features', 'highlighted', 'sort_order', 'active',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price_cents' => 'integer',
            'yearly_price_cents' => 'integer',
            'trial_days' => 'integer',
            'max_offices' => 'integer',
            'max_members' => 'integer',
            'features' => 'array',
            'highlighted' => 'boolean',
            'sort_order' => 'integer',
            'active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<AgencyPlan>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    /**
     * @param  Builder<AgencyPlan>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('monthly_price_cents');
    }

    /**
     * @return array{slug: string, name: string, summary: string, monthly_price_cents: int, yearly_price_cents: int, trial_days: int, max_offices: int|null, max_members: int|null, features: list<string>, highlighted: bool}
     */
    public function toPublicArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'summary' => $this->summary,
            'monthly_price_cents' => $this->monthly_price_cents,
            'yearly_price_cents' => $this->yearly_price_cents,
            'trial_days' => $this->trial_days,
            'max_offices' => $this->max_offices,
            'max_members' => $this->max_members,
            'features' => array_values($this->features),
            'highlighted' => $this->highlighted,
        ];
    }
}
