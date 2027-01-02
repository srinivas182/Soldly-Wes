<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Seller\Portals\PortalPriceCheck;
use App\Domain\Seller\Portals\PortalPriceSheet;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Syndication\Models\Portal;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * HQ > Private selling > Portals (Sprint 75.3, minutes of 2 Jan 2027): portal prices as a spreadsheet, each portal's price
 * page link, and the AI price check with its suggestions. Prices are money, so only super admins change them.
 */
class PortalPricesController extends Controller
{
    public static function routes(): void
    {
        Route::get('private-selling/portal-prices/download', [self::class, 'download'])->name('private-selling.portal-prices.download');
        Route::middleware('platform:super_admin')->group(function (): void {
            Route::post('private-selling/portal-prices/import', [self::class, 'import'])->middleware('throttle:20,1')->name('private-selling.portal-prices.import');
            Route::put('private-selling/portal-price-pages', [self::class, 'pages'])->name('private-selling.portal-price-pages');
            Route::post('private-selling/portal-prices/check', [self::class, 'check'])->middleware('throttle:6,1')->name('private-selling.portal-prices.check');
            Route::post('private-selling/portal-price-suggestions/{suggestion}/accept', [self::class, 'accept'])->whereNumber('suggestion')->name('private-selling.portal-price-suggestions.accept');
            Route::post('private-selling/portal-price-suggestions/{suggestion}/ignore', [self::class, 'ignore'])->whereNumber('suggestion')->name('private-selling.portal-price-suggestions.ignore');
        });
    }

    /** The current prices as CSV, to edit in Excel and upload back. */
    public function download(PortalPriceSheet $sheet): Response
    {
        return response($sheet->download(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="portal-prices.csv"',
        ]);
    }

    /** Reads an uploaded CSV or Excel file. Nothing is saved: HQ previews the rows and saves them in the price table. */
    public function import(Request $request, PortalPriceSheet $sheet): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:2048', 'mimes:csv,txt,xlsx']], [
            'file.mimes' => 'Upload a CSV or Excel (.xlsx) file.',
            'file.max' => 'The file must be 2 MB or smaller.',
        ]);

        return response()->json($sheet->read((string) $request->file('file')?->get()));
    }

    /** Each extra portal's public price page, for the AI price check. */
    public function pages(Request $request): RedirectResponse
    {
        $optional = (array) config('soldly.private_portals.optional');
        $data = $request->validate([
            'pages' => ['present', 'array'],
            'pages.*' => ['nullable', 'url:https', 'max:500'],
        ], ['pages.*.url' => 'Use the full web address of the price page, starting with https://']);
        foreach ($data['pages'] as $key => $url) {
            if (in_array($key, $optional, true)) {
                Portal::query()->where('key', $key)->update(['price_page_url' => $url ?: null]);
            }
        }
        app(AuditLogger::class)->log('private_selling.portal_price_pages', null, [], ['pages' => $data['pages']], $request->user());

        return back()->with('status', 'portal-price-pages-saved');
    }

    public function check(Request $request, PortalPriceCheck $check): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($check->run($user));
    }

    public function accept(Request $request, int $suggestion, PortalPriceCheck $check): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $check->accept($suggestion, $user);

        return back()->with('status', 'portal-price-accepted');
    }

    public function ignore(Request $request, int $suggestion, PortalPriceCheck $check): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $check->ignore($suggestion, $user);

        return back()->with('status', 'portal-price-ignored');
    }
}
