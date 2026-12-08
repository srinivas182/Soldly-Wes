<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Photos and floor plans of public listings, at stable addresses that browsers, search engines
 * and link previews can cache. Only served while the listing has a public page.
 */
class ListingPhotoController extends Controller
{
    public function __invoke(Request $request, string $listing, int $media, string $file, CurrentStorefront $current, PublicListings $listings, MediaStore $store): Response
    {
        $storefront = $current->get();
        abort_if($storefront === null, 404);
        $model = $listings->owned($storefront)->where('public_id', $listing)->first();
        abort_if($model === null || ! in_array($model->status, PublicListings::VISIBLE, true), 404);

        /** @var ListingMedia|null $item */
        $item = $model->media()->whereIn('type', [MediaType::Photo->value, MediaType::FloorPlan->value])->find($media);
        abort_if($item === null, 404);

        $pdf = $file === 'file.pdf';
        $size = basename($file, '.jpg');
        $path = $pdf ? ($item->mime_type === 'application/pdf' ? $item->path : null) : ($item->variant_paths[$size] ?? null);
        abort_if($path === null || (! $pdf && ! array_key_exists($size, PublicListings::SIZES)), 404);

        $etag = '"'.md5($path.'|'.$item->updated_at?->timestamp).'"';
        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, ['ETag' => $etag]);
        }
        $bytes = $store->get($path);
        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type' => $pdf ? 'application/pdf' : 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
