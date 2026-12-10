<?php

namespace App\Domain\Listing\Translations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A listing's headline and description in another language (Sprint 18.5). Translated by AI in
 * Australia, then checked and approved by a person before anyone sees it.
 *
 * @property int $id
 * @property int $listing_id
 * @property string $locale
 * @property string|null $headline
 * @property string|null $description
 * @property string $status draft, approved
 * @property bool $machine
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $updated_at
 */
class ListingTranslation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['machine' => 'boolean', 'approved_at' => 'datetime'];
    }
}
