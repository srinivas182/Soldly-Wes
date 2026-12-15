<?php

namespace App\Domain\Academy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A practice scenario that belongs to one course (Sprint 42.4), so new courses get practice too.
 * Its key in practice sessions is "c" followed by its id.
 *
 * @property int $id
 * @property int $course_id
 * @property string $label
 * @property string $role vendor, buyer, principal or candidate
 * @property string $blurb
 * @property string $brief
 * @property int $position
 * @property-read Course $course
 */
class CourseScenario extends Model
{
    protected $table = 'academy_course_scenarios';

    protected $guarded = ['id'];

    public const ROLES = ['vendor', 'buyer', 'principal', 'candidate'];

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function key(): string
    {
        return 'c'.$this->id;
    }
}
