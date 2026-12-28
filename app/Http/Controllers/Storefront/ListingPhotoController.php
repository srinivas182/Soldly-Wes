<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaLibrary;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Templates\MarketingAssets;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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
        // A listing that is public anywhere has public photos (they go to the portals too). Back-office pages on
        // the main address (template previews, similar homes in a preview) show other storefronts' listings (Sprint 51.4).
        $model = ($storefront !== null ? $listings->owned($storefront)->where('public_id', $listing)->first() : null)
            ?? Listing::acrossAgencies()->where('public_id', $listing)->first();
        abort_if($model === null || ! in_array($model->status, PublicListings::VISIBLE, true), 404);

        /** @var ListingMedia|null $item */
        $item = $model->media()->where(fn ($q) => $q->whereIn('type', [MediaType::Photo->value, MediaType::FloorPlan->value])
            // The agent price guide is public (Sprint 67.1); other documents are shared only through the vault.
            ->orWhere(fn ($d) => $d->where('type', MediaType::Document->value)->whereIn('doc_kind', MediaLibrary::PUBLIC_DOC_KINDS)))->find($media);
        abort_if($item === null || ($item->type === MediaType::Document && $file !== 'file.pdf'), 404);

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

        $response = $this->send($bytes, $pdf ? 'application/pdf' : 'image/jpeg', $etag);
        if ($pdf) {
            // Opens in the page's viewer; "Download" asks for a file with a readable name (Sprint 67.1).
            $name = Str::slug($model->displayAddress().' '.($item->type === MediaType::Document ? 'price guide' : 'floor plan')).'.pdf';
            $response->headers->set('Content-Disposition', ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$name.'"');
        }

        return $response;
    }

    /** The listing's link-preview image (made with its marketing pieces). */
    public function share(string $listing, CurrentStorefront $current, PublicListings $listings, MarketingAssets $assets, MediaStore $store): Response
    {
        $storefront = $current->get();
        abort_if($storefront === null, 404);
        $model = $listings->owned($storefront)->where('public_id', $listing)->first();
        abort_if($model === null || ! in_array($model->status, PublicListings::VISIBLE, true), 404);
        $path = $assets->sharePath($model);
        $bytes = $path !== null ? $store->get($path) : null;
        abort_if($bytes === null, 404);

        return $this->send($bytes, 'image/jpeg', '"'.md5((string) $path).'"');
    }

    private function send(string $bytes, string $type, string $etag): Response
    {
        return response($bytes, 200, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=86400',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
