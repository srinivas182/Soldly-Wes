<?php

namespace App\Domain\Ideas;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * An idea or a problem from an agency, agent or seller (Sprint 35.1).
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $agency_id
 * @property string $area
 * @property string $audience
 * @property string $kind idea, problem or security
 * @property string $title
 * @property string $body
 * @property string|null $page
 * @property array<string, string>|null $context
 * @property string|null $screenshot_path
 * @property string $status
 * @property string|null $status_note
 * @property int|null $merged_into_id
 * @property int $votes_count
 * @property bool $share_name
 * @property Carbon|null $shipped_at
 * @property Carbon|null $hidden_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $user
 */
class Idea extends Model
{
    /** Ideas move New → Planned → Building → Shipped, or Declined; problems New → Confirmed → Fixed, or Can't reproduce. */
    public const IDEA_STATUSES = ['new' => 'New', 'planned' => 'Planned', 'building' => 'Building', 'shipped' => 'Shipped', 'declined' => 'Declined', 'merged' => 'Merged'];

    public const PROBLEM_STATUSES = ['new' => 'New', 'confirmed' => 'Confirmed', 'fixed' => 'Fixed', 'cant_reproduce' => 'Can\'t reproduce', 'merged' => 'Merged'];

    protected $fillable = ['user_id', 'agency_id', 'area', 'audience', 'kind', 'title', 'body', 'page', 'context', 'screenshot_path', 'status', 'status_note', 'share_name'];

    protected function casts(): array
    {
        return ['context' => 'array', 'share_name' => 'boolean', 'shipped_at' => 'datetime', 'hidden_at' => 'datetime'];
    }

    /** @return array<string, string> */
    public function statuses(): array
    {
        return $this->kind === 'idea' ? self::IDEA_STATUSES : self::PROBLEM_STATUSES;
    }

    /** On the board for everyone in its audience. */
    public function isPublic(): bool
    {
        return $this->kind === 'idea' && $this->hidden_at === null && $this->status !== 'merged';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function voters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'idea_votes')->withPivot('created_at');
    }

    /** @return BelongsToMany<User, $this> */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'idea_followers')->withPivot('created_at');
    }

    /** @return BelongsToMany<Release, $this> */
    public function releases(): BelongsToMany
    {
        return $this->belongsToMany(Release::class);
    }
}
