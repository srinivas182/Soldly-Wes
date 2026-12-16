<?php

namespace App\Domain\Academy\Video;

use App\Domain\Listing\Media\SpacesMediaStore;
use Illuminate\Support\Facades\Storage;

/**
 * Where Academy videos and thumbnails live (Sprint 42.4): DigitalOcean Spaces in Sydney, public and served from
 * its CDN; or, on the droplet store, the private local disk served to signed-in people by AcademyMediaController.
 * Paths include a random part, so they can't be guessed.
 */
class VideoStore
{
    public function put(string $path, string $contents, string $mime): void
    {
        if ($this->spaces()) {
            (new SpacesMediaStore((string) config('listing.spaces.bucket'), (string) config('listing.spaces.region'), (string) config('listing.spaces.key'),
                (string) config('listing.spaces.secret'), (string) config('listing.spaces.endpoint')))->putPublic($path, $contents, $mime);

            return;
        }
        Storage::disk('local')->put('academy/'.$path, $contents);
    }

    public function url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        if ($this->spaces()) {
            $cdn = (string) config('listing.spaces.cdn');
            $base = $cdn !== '' ? rtrim($cdn, '/') : 'https://'.config('listing.spaces.bucket').'.'.config('listing.spaces.region').'.cdn.digitaloceanspaces.com';

            return $base.'/'.implode('/', array_map('rawurlencode', explode('/', $path)));
        }

        return route('academy.media', ['path' => $path]);
    }

    /** The local file, for AcademyMediaController (droplet store only). */
    public function localPath(string $path): ?string
    {
        $file = 'academy/'.$path;

        // A file path only when the 'local' disk really is this server's disk (not Spaces, Sprint 49.1).
        return ! $this->spaces() && config('filesystems.disks.local.driver') === 'local' && ! str_contains($path, '..') && Storage::disk('local')->exists($file)
            ? Storage::disk('local')->path($file) : null;
    }

    private function spaces(): bool
    {
        return config('listing.store') === 'spaces';
    }
}
