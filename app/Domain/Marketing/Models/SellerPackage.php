<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A package a private seller can buy from Soldly, shown on the public pricing section.
 * Checkout is added in Sprint 2.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $summary
 * @property int $price_cents GST inclusive
 * @property string $billing_note
 * @property list<string> $features
 * @property bool $highlighted
 * @property int $sort_order
 * @property bool $active
 */
class SellerPackage extends Model
{
    use Auditable;

    protected $fillable = ['storefront_id', 'slug', 'name', 'summary', 'price_cents', 'billing_note', 'features', 'highlighted', 'sort_order', 'active'];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'features' => 'array',
            'highlighted' => 'boolean',
            'sort_order' => 'integer',
            'active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<SellerPackage>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    /**
     * @param  Builder<SellerPackage>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('price_cents');
    }

    /**
     * Shape sent to public pages.
     *
     * @return array{slug: string, name: string, summary: string, price_cents: int, billing_note: string, features: list<string>, highlighted: bool}
     */
    public function toPublicArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'summary' => $this->summary,
            'price_cents' => $this->price_cents,
            'billing_note' => $this->billing_note,
            'features' => $this->features,
            'highlighted' => $this->highlighted,
        ];
    }
}
