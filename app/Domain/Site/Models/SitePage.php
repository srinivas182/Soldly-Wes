<?php

namespace App\Domain\Site\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A page of a site built with the website builder (Sprint 19.4). `draft` is what the editor
 * changes; `published` is what visitors see. Both hold {sections: [...], seo: {title, description}}.
 *
 * @property int $id
 * @property string $site
 * @property string $slug
 * @property string $title
 * @property array{sections: list<array<string, mixed>>, seo: array<string, string>, look?: string} $draft
 * @property array{sections: list<array<string, mixed>>, seo: array<string, string>, look?: string}|null $published
 * @property Carbon|null $published_at
 * @property bool $in_menu
 * @property int|null $updated_by
 * @property Carbon|null $review_requested_at
 * @property int|null $review_requested_by
 * @property string|null $review_note
 * @property Carbon|null $updated_at
 */
class SitePage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['draft' => 'array', 'published' => 'array', 'published_at' => 'datetime', 'in_menu' => 'boolean', 'review_requested_at' => 'datetime'];
    }

    /** @return HasMany<SitePageVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(SitePageVersion::class)->latest('id');
    }

    public function isHome(): bool
    {
        return $this->slug === '';
    }

    /** Draft differs from what is live. */
    public function hasUnpublishedChanges(): bool
    {
        return $this->published === null || $this->draft !== $this->published;
    }

    public function path(): string
    {
        return '/'.$this->slug;
    }
}
