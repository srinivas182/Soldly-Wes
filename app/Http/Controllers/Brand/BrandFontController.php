<?php

namespace App\Http\Controllers\Brand;

use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Serves the bundled brand fonts for storefronts, proposals and previews, cached for a year. */
class BrandFontController extends Controller
{
    public function __invoke(string $file): BinaryFileResponse
    {
        $path = resource_path('fonts/brand/'.basename($file));
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Content-Type' => 'font/ttf', 'Cache-Control' => 'public, max-age=31536000, immutable', 'Access-Control-Allow-Origin' => '*']);
    }
}
