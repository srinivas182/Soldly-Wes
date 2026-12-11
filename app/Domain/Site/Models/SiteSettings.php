<?php

namespace App\Domain\Site\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A site's theme and menus (Sprint 19.4), with a draft and a published copy.
 * {theme: {logo_path, favicon_path, primary, accent, heading_font, body_font},
 *  menus: {header: [{label, href}], footer: [{title, links: [{label, href}]}]}}
 *
 * @property int $id
 * @property string $site
 * @property array<string, mixed> $draft
 * @property array<string, mixed>|null $published
 * @property Carbon|null $published_at
 */
class SiteSettings extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['draft' => 'array', 'published' => 'array', 'published_at' => 'datetime'];
    }
}
