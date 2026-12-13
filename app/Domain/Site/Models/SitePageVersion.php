<?php

namespace App\Domain\Site\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A published copy of a page, kept for history and roll-back (Sprint 19.4).
 *
 * @property int $id
 * @property int $site_page_id
 * @property array{sections: list<array<string, mixed>>, seo: array<string, string>, look?: string} $content
 * @property int|null $published_by
 * @property Carbon|null $created_at
 */
class SitePageVersion extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['content' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
