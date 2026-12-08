<?php

namespace App\Domain\Listing\Media;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/** Files on the private local disk, served by a signed route. For development and tests. */
class LocalMediaStore implements MediaStore
{
    public function name(): string
    {
        return 'local';
    }

    public function put(string $path, string $contents, string $mime): void
    {
        Storage::disk('local')->put('media/'.$path, $contents);
    }

    public function get(string $path): ?string
    {
        return Storage::disk('local')->get('media/'.$path);
    }

    public function delete(string $path): void
    {
        Storage::disk('local')->delete('media/'.$path);
    }

    public function url(string $path, int $minutes = 60): string
    {
        return URL::temporarySignedRoute('media.show', now()->addMinutes($minutes), ['path' => $path]);
    }
}
