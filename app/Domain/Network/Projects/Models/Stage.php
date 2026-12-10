<?php

namespace App\Domain\Network\Projects\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A release or stage of a project (Sprint 18.4).
 *
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property int $position
 */
class Stage extends Model
{
    protected $table = 'project_stages';

    protected $fillable = ['project_id', 'name', 'position'];
}
