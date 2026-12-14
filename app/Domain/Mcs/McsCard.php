<?php

namespace App\Domain\Mcs;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * One MCS card HQ has written (Sprint 35.3).
 *
 * @property int $id
 * @property string $angle
 * @property string $headline
 * @property string $body
 * @property string $cta
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class McsCard extends Model
{
    protected $fillable = ['angle', 'headline', 'body', 'cta', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
