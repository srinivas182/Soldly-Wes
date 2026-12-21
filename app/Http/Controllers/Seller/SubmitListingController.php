<?php

namespace App\Http\Controllers\Seller;

use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingApprovals;
use App\Domain\Listing\Review\ListingChecks;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The seller sends their listing (back) for approval after making changes. */
class SubmitListingController extends Controller
{
    public function __invoke(Request $request, string $listing, ListingApprovals $approvals, ListingChecks $checks): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $model = Listing::acrossAgencies()->where('public_id', $listing)->where('seller_id', $user->id)->firstOrFail();

        // Complete before it can be sent (Sprint 51.2): details, photos, cover photo and floor plan.
        $missing = $checks->stillNeededText($model);
        if ($missing !== null) {
            throw ValidationException::withMessages(['listing' => $missing]);
        }
        $approvals->submit($model, $user);

        return back()->with('status', 'listing-submitted');
    }
}
