<?php

namespace App\Domain\Listing\Reels;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A royalty-free music track HQ uploads for listing videos (Sprint 46.2). Music is off by default;
 * owners choose a track for their own video. The licence note says where it came from.
 *
 * @property int $id
 * @property string $name
 * @property string|null $artist
 * @property string $licence
 * @property string $path
 * @property string $mime_type
 * @property int $size_bytes
 * @property bool $active
 * @property int|null $uploaded_by
 * @property Carbon|null $created_at
 */
class ReelMusicTrack extends Model
{
    protected $fillable = ['name', 'artist', 'licence', 'path', 'mime_type', 'size_bytes', 'active', 'uploaded_by'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'size_bytes' => 'integer'];
    }

    public function label(): string
    {
        return $this->artist !== null && $this->artist !== '' ? "{$this->name} ({$this->artist})" : $this->name;
    }
}
