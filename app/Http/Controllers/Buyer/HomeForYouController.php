<?php

namespace App\Http\Controllers\Buyer;

use App\Domain\Buyer\BuyerProfiles;
use App\Domain\Buyer\Invitations;
use App\Domain\Buyer\Models\BuyerInvitation;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A home sent to a matched buyer (an invitation or a pre-market preview), by its private link:
 * see it, reply to the seller (which shares the buyer's name and email), or say no thanks.
 */
class HomeForYouController extends Controller
{
    public static function routes(): void
    {
        $token = '[A-Za-z0-9]{32}';
        Route::get('homes-for-you/{token}', [self::class, 'show'])->where('token', $token)->middleware('throttle:60,1')->name('homes-for-you.show');
        Route::post('homes-for-you/{token}/reply', [self::class, 'reply'])->where('token', $token)->middleware('throttle:public-forms')->name('homes-for-you.reply');
        Route::post('homes-for-you/{token}/decline', [self::class, 'decline'])->where('token', $token)->middleware('throttle:public-forms')->name('homes-for-you.decline');
        Route::get('homes-for-you/{token}/stop', [self::class, 'stop'])->where('token', $token)->middleware('throttle:public-forms')->name('homes-for-you.stop');
    }

    public function __construct(private readonly Invitations $invitations, private readonly PublicListings $listings) {}

    public function show(string $token): Response
    {
        $invitation = $this->find($token);
        $this->invitations->opened($invitation);
        /** @var Listing $listing */
        $listing = $invitation->listing;
        $live = in_array($listing->status, PublicListings::VISIBLE, true);
        $page = $this->listings->page($listing);

        return Inertia::render('buyer/home-for-you', [
            'token' => $invitation->token,
            'kind' => $invitation->kind,
            'status' => $invitation->status,
            'reasons' => $invitation->reasons ?? [],
            'home' => [
                // A preview never shows the street address: only the suburb.
                'address' => $invitation->kind === 'preview' ? "{$listing->suburb_name} {$listing->state} {$listing->postcode}" : $listing->displayAddress(),
                'type' => $this->listings->typeLabel($listing),
                'headline' => $listing->headline,
                'description' => $listing->description,
                'price' => $this->listings->price($listing),
                'beds' => $listing->bedrooms,
                'baths' => $listing->bathrooms,
                'cars' => $listing->car_spaces,
                'photo' => $live ? ($page['photos'][0]['src'] ?? null) : null,
                'url' => $live ? $this->listings->absoluteUrl($listing) : null,
            ],
            'buyer' => ['name' => $invitation->user->name, 'email' => $invitation->user->email],
        ]);
    }

    public function reply(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->find($token);
        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/'],
        ], ['phone.regex' => 'Enter a phone number, or leave it empty.']);
        if ($invitation->status !== 'replied') {
            $this->invitations->reply($invitation, $data['message'] ?? null, $data['phone'] ?? null);
        }

        return back()->with('status', 'Sent. The seller now has your name and email and will be in touch.');
    }

    public function decline(string $token): RedirectResponse
    {
        $this->invitations->decline($this->find($token));

        return back()->with('status', 'Thanks. The seller is not told who you are.');
    }

    public function stop(string $token, BuyerProfiles $profiles): Response
    {
        $invitation = $this->find($token);
        $profiles->update($invitation->user, ['open_to_contact' => false]);

        return Inertia::render('buyer/home-for-you-stopped');
    }

    private function find(string $token): BuyerInvitation
    {
        $invitation = BuyerInvitation::query()->where('token', $token)->with(['listing', 'user'])->first();
        abort_if($invitation === null || $invitation->listing === null, 404);

        return $invitation;
    }
}
