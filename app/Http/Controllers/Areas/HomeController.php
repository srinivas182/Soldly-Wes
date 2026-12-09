<?php

namespace App\Http\Controllers\Areas;

use App\Domain\Identity\AreaResolver;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * /dashboard sends each person to the area that fits them best.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, AreaResolver $areas): RedirectResponse
    {
        // Signing in on the developer portal (Sprint 13.1) lands on the developer's apps.
        if ($request->attributes->get('site') === 'developers') {
            return redirect('/apps');
        }

        return redirect($areas->home($this->authUser($request))->path());
    }
}
