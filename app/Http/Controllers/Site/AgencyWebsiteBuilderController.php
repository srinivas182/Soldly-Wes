<?php

namespace App\Http\Controllers\Site;

use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Site\SiteBuilder;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * The website builder for an agency's own storefront (Sprint 19.5). Same screens and engine as
 * the super admin's, reaching only this agency's storefront. The agency's brand kit sets the
 * logo, colours and fonts, so only pages and menus are edited here.
 */
class AgencyWebsiteBuilderController extends WebsiteBuilderController
{
    public static function routes(): void
    {
        Route::prefix('website-builder')->name('website-builder.')->group(function () {
            Route::get('/', [self::class, 'index'])->name('index');
            Route::post('pages', [self::class, 'store'])->name('pages.store');
            Route::get('pages/{page}', [self::class, 'edit'])->whereNumber('page')->name('pages.edit');
            Route::put('pages/{page}', [self::class, 'update'])->whereNumber('page')->name('pages.update');
            Route::post('pages/{page}/publish', [self::class, 'publish'])->whereNumber('page')->name('pages.publish');
            Route::post('pages/{page}/discard', [self::class, 'discard'])->whereNumber('page')->name('pages.discard');
            Route::post('pages/{page}/unpublish', [self::class, 'unpublish'])->whereNumber('page')->name('pages.unpublish');
            Route::post('pages/{page}/versions/{version}/restore', [self::class, 'restore'])->whereNumber(['page', 'version'])->name('pages.restore');
            Route::delete('pages/{page}', [self::class, 'destroy'])->whereNumber('page')->name('pages.destroy');
            Route::get('pages/{page}/preview', [self::class, 'preview'])->whereNumber('page')->name('pages.preview');
            Route::post('settings', [self::class, 'settings'])->name('settings');
            Route::post('images', [self::class, 'image'])->middleware('throttle:60,1')->name('images');
            Route::post('pages/{page}/ai/draft', [self::class, 'aiDraft'])->whereNumber('page')->middleware('throttle:10,1')->name('pages.ai.draft'); // Sprint 30.6
            Route::post('pages/{page}/ai/rewrite', [self::class, 'aiRewrite'])->whereNumber('page')->middleware('throttle:30,1')->name('pages.ai.rewrite');
            Route::get('templates/{template}/preview', [self::class, 'previewTemplate'])->name('templates.preview');
            Route::post('templates/{template}/apply', [self::class, 'applyTemplate'])->middleware('throttle:10,1')->name('templates.apply'); // Sprint 30.7
            Route::post('pages/{page}/review', [self::class, 'review'])->whereNumber('page')->middleware('throttle:30,1')->name('pages.review');
        });
    }

    protected function sites(Request $request): array
    {
        $agency = app(CurrentAgency::class)->get();
        abort_if($agency === null, 404);
        $storefront = Storefront::query()->where('agency_id', $agency->id)->first();
        abort_if($storefront === null, 404, 'Set up your storefront first.');
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return ['storefront' => ['label' => $storefront->name.' ('.$storefront->host().')', 'site' => SiteBuilder::forStorefront($storefront), 'storefront' => $storefront, 'url' => $scheme.'://'.$storefront->host()]];
    }

    protected function base(): string
    {
        return '/agency/website-builder';
    }

    protected function shell(): string
    {
        return 'agency';
    }

    protected function related(string $key): array
    {
        return [['label' => 'Brand kit: logo, colours and fonts', 'href' => '/agency/marketing'], ['label' => 'Storefront settings', 'href' => '/agency/storefront']];
    }
}
