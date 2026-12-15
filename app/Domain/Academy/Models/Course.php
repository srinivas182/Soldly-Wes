<?php

namespace App\Domain\Academy\Models;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An Academy course (Sprint 41). HQ's common courses have no agency.
 *
 * @property int $id
 * @property int|null $agency_id
 * @property string $title
 * @property string $slug
 * @property string|null $summary
 * @property string $topic
 * @property string $level
 * @property string $status draft or published
 * @property bool $ai_draft
 * @property int $position
 * @property int|null $created_by
 * @property string|null $starter_key
 * @property int $starter_version
 * @property bool $hq_edited
 * @property list<string>|null $outcomes
 * @property Carbon|null $checked_on
 * @property string|null $reviewed_by who signed off the content (Sprint 42.5)
 * @property Carbon|null $reviewed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Agency|null $agency
 * @property-read Collection<int, Lesson> $lessons
 */
class Course extends Model
{
    protected $table = 'academy_courses';

    protected $guarded = ['id'];

    /** Topics, in the order agents see them. */
    public const TOPICS = [
        'prospecting' => 'Prospecting and appraisals',
        'selling' => 'Selling and vendor care',
        'negotiation' => 'Negotiation',
        'buyers' => 'Working with buyers',
        'upselling' => 'Upselling your services',
        'market' => 'Market conditions',
        'interviews' => 'Interviews and career',
    ];

    public const LEVELS = ['starter' => 'Starter', 'core' => 'Core', 'advanced' => 'Advanced'];

    protected function casts(): array
    {
        return ['ai_draft' => 'boolean', 'hq_edited' => 'boolean', 'outcomes' => 'array', 'checked_on' => 'date', 'reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** Starter courses must be signed off before videos are made (Sprint 42.5). */
    public function needsSignOff(): bool
    {
        return $this->starter_key !== null && $this->agency_id === null && $this->reviewed_at === null;
    }

    /** @return HasMany<CourseScenario, $this> */
    public function scenarios(): HasMany
    {
        return $this->hasMany(CourseScenario::class)->orderBy('position');
    }

    /** @return HasMany<Lesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Published courses a member of this agency may see: HQ's plus the agency's own.
     *
     * @param  Builder<Course>  $query
     * @return Builder<Course>
     */
    public function scopeVisibleTo(Builder $query, ?int $agencyId): Builder
    {
        return $query->where('status', 'published')
            ->where(fn (Builder $q) => $q->whereNull('agency_id')->when($agencyId !== null, fn (Builder $w) => $w->orWhere('agency_id', $agencyId)));
    }
}
