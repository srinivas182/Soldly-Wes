<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Reels\ListingReel;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Listing reels (Sprint 16.4). On the storefront at a stable address while the listing is public;
 * for owners through short-lived signed links, to watch or download. Byte ranges are supported so
 * phones can play and seek the video.
 */
class ListingReelController extends Controller
{
    public function __construct(private readonly MediaStore $store) {}

    public function show(Request $request, string $listing, string $version, string $ext, CurrentStorefront $current, PublicListings $listings): Response
    {
        $storefront = $current->get();
        abort_if($storefront === null, 404);
        $model = $listings->owned($storefront)->where('public_id', $listing)->first();
        abort_if($model === null || ! in_array($model->status, PublicListings::VISIBLE, true), 404);
        $reel = ListingReel::query()->where('listing_id', $model->id)->where('status', 'ready')->first();
        abort_if($reel === null || $reel->version() !== $version, 404);

        return $this->send($request, $reel, $ext, null);
    }

    /** Signed links from the owner's marketing panel. */
    public function file(Request $request, ListingReel $reel, string $ext): Response
    {
        abort_unless($reel->status === 'ready', 404);
        // Square and landscape versions (Sprint 46.2); the vertical reel has no shape parameter.
        $shape = (string) $request->query('shape', '');
        $file = $shape !== '' ? ($reel->files[$shape] ?? null) : null;
        abort_if($shape !== '' && $file === null, 404);
        $name = $request->boolean('download') ? Str::slug(($reel->listing->suburb_name ?? 'listing').' reel'.($shape !== '' ? ' '.$shape : '')).'.'.$ext : null;

        return $this->send($request, $reel, $ext, $name, $file);
    }

    /** @param  array{path: string, poster_path: string, size_bytes: int}|null  $file */
    private function send(Request $request, ListingReel $reel, string $ext, ?string $downloadName, ?array $file = null): Response
    {
        $path = $file !== null ? ($ext === 'mp4' ? $file['path'] : $file['poster_path']) : ($ext === 'mp4' ? $reel->path : $reel->poster_path);
        $bytes = $path !== null ? $this->store->get($path) : null;
        abort_if($bytes === null, 404);
        $etag = '"'.md5((string) $path).'"';
        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, ['ETag' => $etag]);
        }
        $headers = [
            'Content-Type' => $ext === 'mp4' ? 'video/mp4' : 'image/jpeg',
            'Cache-Control' => $downloadName !== null ? 'private, max-age=600' : 'public, max-age=86400',
            'ETag' => $etag,
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($downloadName !== null) {
            $headers['Content-Disposition'] = 'attachment; filename="'.$downloadName.'"';
        }
        $size = strlen($bytes);
        $range = (string) $request->headers->get('Range', '');
        if ($ext === 'mp4' && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $m) === 1 && ($m[1] !== '' || $m[2] !== '')) {
            $start = $m[1] === '' ? max(0, $size - (int) $m[2]) : (int) $m[1];
            $end = $m[1] === '' || $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);
            if ($start > $end || $start >= $size) {
                return response('', 416, ['Content-Range' => "bytes */{$size}"]);
            }

            return response(substr($bytes, $start, $end - $start + 1), 206, [...$headers, 'Content-Range' => "bytes {$start}-{$end}/{$size}"]);
        }

        return response($bytes, 200, $headers);
    }
}
