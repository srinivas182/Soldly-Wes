<?php

namespace App\Domain\Listing\Reels;

use App\Domain\Listing\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A listing's vertical video reel (Sprint 16.4), made from its photos with ffmpeg.
 *
 * @property int $id
 * @property int $listing_id
 * @property string $status pending, ready or failed
 * @property string|null $path
 * @property string|null $poster_path
 * @property string|null $made_from
 * @property string|null $seconds
 * @property int|null $size_bytes
 * @property string|null $error
 * @property Carbon|null $made_at
 * @property array<string, array{path: string, poster_path: string, size_bytes: int}>|null $files square and landscape (Sprint 46.2)
 * @property array{photo_ids?: list<int>, length?: int, music?: int|null, qr?: bool}|null $settings the owner's choices (Sprint 46.2)
 * @property-read Listing|null $listing
 */
class ListingReel extends Model
{
    protected $fillable = ['listing_id', 'status', 'path', 'poster_path', 'made_from', 'seconds', 'size_bytes', 'error', 'made_at', 'files', 'settings'];

    protected function casts(): array
    {
        return ['made_at' => 'datetime', 'size_bytes' => 'integer', 'files' => 'array', 'settings' => 'array'];
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /** The file name part used in public addresses: changes whenever the reel is remade. */
    public function version(): string
    {
        return substr((string) $this->made_from, 0, 16);
    }
}
