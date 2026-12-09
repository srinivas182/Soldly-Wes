<?php

namespace App\Domain\Brand\Models;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An agency's brand kit (office_id null), or an office's changes to it.
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $office_id
 * @property string|null $logo_path
 * @property string|null $logo_reversed_path
 * @property string|null $icon_path
 * @property array{primary?: string, secondary?: string, accent?: string}|null $colours
 * @property string|null $heading_font
 * @property string|null $body_font
 * @property string|null $licensee_name
 * @property string|null $licence_number
 * @property string|null $abn
 * @property string|null $disclaimer
 * @property string|null $tone
 * @property string|null $avoid_words
 * @property string|null $tagline
 * @property string|null $hero_path
 * @property list<string>|null $locked
 * @property bool $approve_headshots
 * @property bool $templates_per_listing
 * @property int|null $updated_by
 * @property Carbon|null $updated_at
 */
class BrandKit extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['approve_headshots' => false, 'templates_per_listing' => true];

    protected function casts(): array
    {
        return ['colours' => 'array', 'locked' => 'array', 'approve_headshots' => 'boolean', 'templates_per_listing' => 'boolean'];
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
