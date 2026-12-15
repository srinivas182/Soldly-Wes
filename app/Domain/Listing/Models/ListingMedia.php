<?php

namespace App\Domain\Listing\Models;

use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Shared\Outbox\SavesInTransaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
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
 * @property array<string, string>|null $variant_paths
 * @property list<array{key: string, message: string}>|null $checks
 * @property string|null $visibility
 * @property string|null $doc_kind
 * @property string|null $original_name
 * @property string|null $room
 * @property int|null $room_confidence
 * @property string|null $phash
 * @property Carbon|null $coached_at
 * @property array<string, string>|null $original_paths the photo as uploaded, while an enhanced version is used (Sprint 44.1)
 * @property string|null $enhance_status queued, processing, done or failed
 * @property string|null $enhance_mode touch or change
 * @property string|null $enhance_image_id
 * @property string|null $enhance_reference
 * @property string|null $enhance_error
 * @property int $enhance_checks
 * @property Carbon|null $enhanced_at
 */
class ListingMedia extends Model
{
    use SavesInTransaction;

    protected $table = 'listing_media';

    protected $fillable = [
        'listing_id', 'type', 'disk', 'path', 'url', 'position', 'caption', 'width', 'height',
        'mime_type', 'size_bytes', 'is_hero', 'is_digitally_altered', 'variant_paths', 'checks', 'visibility',
        'doc_kind', 'original_name', 'room', 'room_confidence', 'phash', 'coached_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => MediaType::class,
            'is_hero' => 'boolean',
            'is_digitally_altered' => 'boolean',
            'original_paths' => 'array',
            'enhanced_at' => 'datetime',
            'variant_paths' => 'array',
            'checks' => 'array',
            'room_confidence' => 'integer',
            'coached_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (ListingMedia $model) => $model->recordListingEvent('saved'));
        static::deleted(fn (ListingMedia $model) => $model->recordListingEvent('deleted'));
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

        if (in_array($this->disk, ['local', 'spaces'], true) && $this->variant_paths !== null) {
            return app(MediaStore::class)->url($this->variant_paths['large'] ?? $this->path);
        }

        return Storage::disk($this->disk)->url($this->path);
    }

    private function recordListingEvent(string $action): void
    {
        $listing = Listing::acrossAgencies()->withTrashed()->find($this->listing_id);

        app(Outbox::class)->record('listing', $this->listing_id, 'listing.media_changed', ['media_id' => $this->id, 'action' => $action], $listing?->agency_id);
    }
}
