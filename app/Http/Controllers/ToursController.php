<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Remembers which guided tours a person has finished or skipped (Sprint 14.7). */
class ToursController extends Controller
{
    public const TOURS = ['seller', 'buyer', 'agent', 'agency'];

    public function seen(Request $request, string $tour): RedirectResponse
    {
        abort_unless(in_array($tour, self::TOURS, true), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $seen = array_values(array_unique([...(array) ($user->tours_seen ?? []), $tour]));
        $user->forceFill(['tours_seen' => $seen])->save();

        return back();
    }
}
