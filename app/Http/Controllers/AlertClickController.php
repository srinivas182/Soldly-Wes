<?php

namespace App\Http\Controllers;

use App\Domain\Buyer\Alerts;
use App\Domain\Buyer\Models\AlertDelivery;
use App\Domain\Listing\Public\PublicListings;
use Illuminate\Http\RedirectResponse;

/**
 * Links in alert emails and phone notifications: counts the click (the search is still wanted),
 * then opens the home on the storefront that shows it.
 */
class AlertClickController extends Controller
{
    public function __invoke(string $token, Alerts $alerts, PublicListings $listings): RedirectResponse
    {
        $delivery = AlertDelivery::query()->where('token', $token)->with(['listing', 'search'])->first();
        $listing = $delivery?->listing;
        abort_if($delivery === null || $listing === null, 404);

        if ($delivery->clicked_at === null) {
            $delivery->forceFill(['clicked_at' => now()])->save();
        }
        if ($delivery->search !== null) {
            $alerts->opened($delivery->search);
        }

        return redirect($listings->absoluteUrl($listing));
    }
}
