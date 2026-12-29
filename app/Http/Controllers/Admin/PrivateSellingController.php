<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Seller\HqPrivateSelling;
use App\Domain\Seller\PrivateSelling;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Private selling (Sprint 69.5): one desk for the home owners Soldly sells to directly. */
class PrivateSellingController extends Controller
{
    public static function routes(): void
    {
        Route::get('private-selling', [self::class, 'index'])->name('private-selling');
        // Opening or closing private selling changes the public site and checkout: super admins only, password confirmed.
        Route::put('private-selling/open', [self::class, 'open'])->middleware(['platform:super_admin', 'password.confirm'])->name('private-selling.open');
        // Until each has its own page (Sprint 69.6), the menu opens the page that already does the work, filtered to private sellers.
        foreach ([
            'listings' => '/admin/listings?owner=private&status=pending_approval',
            'questions' => '/admin/enquiries?type=seller',
            'orders' => '/admin/billing',
            'portals' => '/admin/storefront/portals',
            'settings' => '/admin/pricing',
            'sellers' => '/admin/listings?owner=private',
            'assisted' => '/admin/private-selling#assisted-title',
            'follow-up' => '/admin/private-selling#needs-title',
        ] as $page => $to) {
            Route::redirect("private-selling/{$page}", $to)->name("private-selling.{$page}");
        }
    }

    public function index(Request $request, HqPrivateSelling $desk, PrivateSelling $selling): Response
    {
        return Inertia::render('admin/private-selling', [
            ...$desk->overview(),
            'open' => $selling->open(),
            'canSwitch' => $request->user()?->isSuperAdmin() === true,
        ]);
    }

    public function open(Request $request, PrivateSelling $selling): RedirectResponse
    {
        $data = $request->validate(['open' => ['required', 'boolean']]);
        $user = $request->user();
        abort_if($user === null, 403);
        $selling->set((bool) $data['open'], $user);

        return back()->with('status', $data['open'] ? 'private-selling-opened' : 'private-selling-closed');
    }
}
