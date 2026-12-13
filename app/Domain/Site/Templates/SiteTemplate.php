<?php

namespace App\Domain\Site\Templates;

use App\Domain\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A ready-made website: a set of pages an agency applies as drafts (Sprint 30.7).
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $description
 * @property list<array{title: string, slug: string, in_menu: bool, sections: list<array<string, mixed>>, look?: string}> $pages
 * @property bool $builtin
 * @property bool $active
 * @property int $sort_order
 */
class SiteTemplate extends Model
{
    use Auditable;

    protected $fillable = ['key', 'name', 'description', 'pages', 'builtin', 'active', 'sort_order'];

    protected function casts(): array
    {
        return ['pages' => 'array', 'builtin' => 'boolean', 'active' => 'boolean', 'sort_order' => 'integer'];
    }

    /**
     * @param  Builder<SiteTemplate>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }
}
