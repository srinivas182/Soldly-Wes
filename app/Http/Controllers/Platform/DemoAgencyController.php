<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Demo\DemoAgencyEntry;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** "Open the demo agency" (Sprint 52.4): signs a visitor in as the demo agency's principal, on the demo only. */
class DemoAgencyController extends Controller
{
    public function __invoke(Request $request, DemoAgencyEntry $entry): RedirectResponse
    {
        $principal = $entry->principal();
        abort_unless($entry->available() && $principal !== null, 404);

        // Someone already signed in keeps their own session.
        if ($request->user() === null) {
            Auth::login($principal);
            $request->session()->regenerate();
            $request->session()->put(DemoAgencyEntry::SESSION, true);
        }

        return redirect('/agency');
    }
}
