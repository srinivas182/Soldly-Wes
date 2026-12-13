<?php

namespace App\Domain\Listing\Import;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $listing_import_id
 * @property int|null $listing_id
 * @property string $unique_id
 * @property string $action
 * @property array<string, mixed>|null $previous
 * @property int $photos_expected
 * @property int $photos_done
 * @property int $photos_failed
 * @property string|null $agent_key
 * @property bool $history
 */
class ListingImportItem extends Model
{
    protected $fillable = ['listing_import_id', 'listing_id', 'unique_id', 'action', 'previous', 'photos_expected', 'photos_done', 'photos_failed', 'agent_key', 'history'];

    protected function casts(): array
    {
        return ['previous' => 'array', 'history' => 'boolean'];
    }
}
