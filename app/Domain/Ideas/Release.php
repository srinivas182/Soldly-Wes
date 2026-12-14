<?php

namespace App\Domain\Ideas;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A "What's new" entry: what changed, who it is for, and the ideas it came from (Sprint 35.1).
 *
 * @property int $id
 * @property string $title
 * @property string $body
 * @property string $audience everyone, pro or seller
 * @property Carbon|null $published_at
 * @property bool $show_on_site under "Recently added" on soldsolo.com.au once published (Sprint 36.2)
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Release extends Model
{
    public const AUDIENCES = ['everyone' => 'Everyone', 'pro' => 'Agencies and agents', 'seller' => 'Private sellers'];

    protected $fillable = ['title', 'body', 'audience', 'created_by', 'show_on_site'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'show_on_site' => 'boolean'];
    }

    /** @return BelongsToMany<Idea, $this> */
    public function ideas(): BelongsToMany
    {
        return $this->belongsToMany(Idea::class);
    }
}
