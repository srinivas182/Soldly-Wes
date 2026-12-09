<?php

namespace App\Http\Controllers\Areas;

use App\Domain\Buyer\BuyerDashboard;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The buyer's dashboard (mockup 05, Sprint 9.4): the next step first, then new matches, homes
 * sellers sent, saved homes, inspections, offers, paperwork, steps to settlement and the
 * ready-to-buy checklist.
 */
class BuyerHomeController extends Controller
{
    public function __invoke(Request $request, BuyerDashboard $dashboard): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return Inertia::render('areas/buyer/home', $dashboard->for($user));
    }
}
