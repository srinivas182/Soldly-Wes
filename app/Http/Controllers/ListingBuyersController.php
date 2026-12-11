<?php

namespace App\Http\Controllers;

use App\Domain\Buyer\Invitations;
use App\Domain\Inspection\InspectionAccess;
use App\Domain\Listing\Models\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * "Send to matched buyers": a seller or agency puts their listing in front of the matched buyers
 * who asked to hear from sellers (an invitation once live, a preview before). SoldSolo sends it.
 */
class ListingBuyersController extends Controller
{
    public static function routes(string $area): void
    {
        Route::post('listings/{listing}/buyers/{kind}', [self::class, 'send'])->defaults('area', $area)
            ->where(['listing' => '[0-9a-z]{26}', 'kind' => 'invite|preview'])->middleware('throttle:10,1')->name('listings.buyers.send');
    }

    public function __construct(private readonly InspectionAccess $access, private readonly Invitations $invitations) {}

    public function send(Request $request, string $listing, string $kind): RedirectResponse
    {
        $user = $this->authUser($request);
        $area = (string) $request->route('area');
        abort_unless(in_array($area, ['seller', 'agent', 'agency'], true), 404);
        /** @var Listing $model */
        $model = $this->access->listings($user, $area)->where('public_id', $listing)->firstOrFail();

        $sent = $this->invitations->send($model, $kind, $user);

        return back()->with('status', match (true) {
            $sent === 0 => 'No new matched buyers to send to right now. We will keep matching as buyers join.',
            $kind === 'preview' => "Your preview went to {$sent} matched ".($sent === 1 ? 'buyer' : 'buyers').'. Replies come to your inbox.',
            default => "Your home went to {$sent} matched ".($sent === 1 ? 'buyer' : 'buyers').'. Replies come to your inbox.',
        });
    }
}
