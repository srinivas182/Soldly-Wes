<?php

namespace App\Http\Controllers;

use App\Domain\Ads\AdCampaign;
use App\Domain\Ads\Ads;
use App\Domain\Listing\Media\MediaStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

/** The ad's landing link on the agency's storefront, and its pictures (Sprint 33.8). */
class AdPublicController extends Controller
{
    public static function storefrontRoutes(): void
    {
        Route::get('go/{token}', [self::class, 'land'])->where('token', '[a-z0-9]{24}')->middleware('throttle:120,1')->name('ads.land');
    }

    public static function routes(): void
    {
        Route::get('ad-images/{token}/{size}.jpg', [self::class, 'image'])->where(['token' => '[a-z0-9]{24}', 'size' => 'square|portrait|story|link'])->middleware('throttle:240,1')->name('ads.image');
    }

    public function land(string $token, Ads $ads): RedirectResponse
    {
        $ad = $ads->landed($token) ?? abort(404);

        return redirect()->to($ads->destination($ad));
    }

    public function image(string $token, string $size, MediaStore $store): Response
    {
        $creative = AdCampaign::query()->where('token', $token)->first()?->creative;
        $path = $creative['images'][$size] ?? null;
        $bytes = is_string($path) ? $store->get($path) : null;
        abort_if($bytes === null, 404);

        return response($bytes, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=86400']);
    }
}
