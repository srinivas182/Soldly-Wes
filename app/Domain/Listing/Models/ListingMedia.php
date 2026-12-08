<?php

namespace App\Domain\Listing\Models;

use App\Domain\Listing\Enums\MediaType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A photo, floor plan, video, virtual tour or document attached to a listing.
 *
 * @property int $id
 * @property int $listing_id
 * @property MediaType $type
 * @property string|null $disk
 * @property string|null $path
 * @property string|null $url
 * @property int $position
 * @property string|null $caption
 * @property int|null $width
 * @property int|null $height
 * @property string|null $mime_type
 * @property int|null $size_bytes
 * @property bool $is_hero
 * @property bool $is_digitally_altered
 */
class ListingMedia extends Model
{
    protected $table = 'listing_media';

    protected $fillable = [
        'listing_id', 'type', 'disk', 'path', 'url', 'position', 'caption', 'width', 'height',
        'mime_type', 'size_bytes', 'is_hero', 'is_digitally_altered',
    ];

    protected function casts(): array
    {
        return [
            'type' => MediaType::class,
            'is_hero' => 'boolean',
            'is_digitally_altered' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    /** A public URL: the external URL if set, otherwise the stored file's URL. */
    public function publicUrl(): ?string
    {
        if ($this->url !== null) {
            return $this->url;
        }

        if ($this->path === null) {
            return null;
        }

        return Storage::disk($this->disk)->url($this->path);
    }
}
