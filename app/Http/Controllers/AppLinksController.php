<?php

namespace App\Http\Controllers;

use App\Domain\Mobile\AppLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

/** The files phones read to open site links in the app (Sprint 15B.3). 404 until set up. */
class AppLinksController extends Controller
{
    public static function routes(): void
    {
        Route::get('.well-known/assetlinks.json', [self::class, 'android'])->name('app-links.android');
        Route::get('.well-known/apple-app-site-association', [self::class, 'apple'])->name('app-links.apple');
        Route::get('apple-app-site-association', [self::class, 'apple']);
    }

    public function android(AppLinks $links): JsonResponse
    {
        $data = $links->assetLinks();
        abort_if($data === null, 404);

        return response()->json($data)->header('Cache-Control', 'public, max-age=3600');
    }

    public function apple(AppLinks $links): JsonResponse
    {
        $data = $links->appleAssociation();
        abort_if($data === null, 404);

        return response()->json($data, 200, [], JSON_UNESCAPED_SLASHES)->header('Cache-Control', 'public, max-age=3600');
    }
}
