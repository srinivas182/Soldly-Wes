<?php

namespace App\Domain\Network\Projects\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A floor plan, price list, brochure or contract for a project (Sprint 18.4).
 *
 * @property int $id
 * @property int $project_id
 * @property string $title
 * @property string $path
 * @property int $size
 * @property int|null $uploaded_by
 */
class ProjectDocument extends Model
{
    protected $guarded = ['id'];
}
