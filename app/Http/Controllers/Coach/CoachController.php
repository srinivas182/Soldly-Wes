<?php

namespace App\Http\Controllers\Coach;

use App\Domain\Inspection\InspectionAccess;
use App\Domain\Listing\Coach\PriceSpeedCoach;
use App\Domain\Listing\Models\Listing;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/** "Check again now" for the price and speed coach (Sprint 16.1), for sellers and agents. */
class CoachController extends Controller
{
    public static function routes(string $area): void
    {
        Route::post('listings/{listing}/coach', [self::class, 'run'])->defaults('area', $area)->where('listing', '[0-9a-z]{26}')->middleware('throttle:6,60')->name('listings.coach');
    }

    public function run(Request $request, string $listing, PriceSpeedCoach $coach, InspectionAccess $access): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $area = (string) $request->route('area');
        $model = $access->listings($user, $area)->where('public_id', $listing)->firstOrFail();
        abort_unless(in_array($model->status->value, PriceSpeedCoach::LIVE, true), 422, 'The coach checks live listings.');
        $coach->check($model);

        return back()->with('status', 'Checked just now.');
    }

    /** @return array<string, mixed>|null */
    public static function forListing(Listing $listing): ?array
    {
        return app(PriceSpeedCoach::class)->latest($listing)?->toDisplay();
    }
}
