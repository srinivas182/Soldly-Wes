<?php

namespace App\Http\Controllers;

use App\Domain\Site\SitePages;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Developer\DeveloperPortalController;
use App\Http\Controllers\Platform\HomeController as SoftwareHome;
use App\Http\Controllers\Storefront\HomeController as StorefrontHome;
use Illuminate\Http\Request;
use Inertia\Response;

/**
 * "/" on the platform domain is the page that sells SoldSolo to agencies and agents (Sprint 36.1,
 * back from /for-agents: listings live on agencies' own sites and homes.), the storefront home page
 * on a storefront's domain, and the developer portal's home on the developers domain.
 */
class SiteHomeController extends Controller
{
    public function __invoke(CurrentStorefront $current, Request $request, SitePages $pages): Response
    {
        if ($request->attributes->get('site') === 'developers') {
            return app()->call([app(DeveloperPortalController::class), 'home']);
        }
        // A home page published with the website builder replaces the built-in one (Sprint 19.4).
        $home = $pages->live($request, '');
        if ($home !== null && $home->published !== null) {
            return $pages->render($home, $home->published);
        }

        return $current->has() ? app()->call(StorefrontHome::class) : app()->call(SoftwareHome::class);
    }
}
