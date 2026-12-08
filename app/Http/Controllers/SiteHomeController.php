<?php

namespace App\Http\Controllers;

use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Platform\HomeController as PlatformHome;
use App\Http\Controllers\Storefront\HomeController as StorefrontHome;
use Inertia\Response;

/**
 * "/" is the agency landing page on the platform domain and the storefront home page on a
 * storefront's domain.
 */
class SiteHomeController extends Controller
{
    public function __invoke(CurrentStorefront $current): Response
    {
        return $current->has() ? app()->call(StorefrontHome::class) : app()->call(PlatformHome::class);
    }
}
