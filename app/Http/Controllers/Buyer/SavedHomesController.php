<?php

namespace App\Http\Controllers\Buyer;

use App\Domain\Buyer\Models\SavedHome;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Saved homes: the heart on a listing, and the buyer's list with what changed on each home.
 */
class SavedHomesController extends Controller
{
    public function __construct(private readonly PublicListings $listings) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('areas/buyer/saved', [
            'homes' => SavedHome::query()->where('user_id', $user->id)->with(['listing.photos'])->latest('id')->get()
                ->filter(fn (SavedHome $s) => $s->listing !== null)
                ->map(function (SavedHome $s) {
                    /** @var Listing $listing */
                    $listing = $s->listing;

                    return [
                        'id' => $s->id,
                        'card' => $this->listings->card($listing),
                        'link' => $this->listings->absoluteUrl($listing),
                        'notify' => $s->notify,
                        'note' => (string) $s->note,
                        'change' => $s->last_change,
                        'changed' => $s->last_change_at?->setTimezone('Australia/Sydney')->format('j M'),
                    ];
                })->values(),
        ]);
    }

    /** The heart on a listing: saves the home, or un-saves it if it was saved. */
    public function toggle(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $listing = $this->listing((string) $request->input('listing', ''));
        $saved = SavedHome::query()->where('user_id', $user->id)->where('listing_id', $listing->id)->first();
        if ($saved !== null) {
            $saved->delete();

            return back()->with('status', 'Removed from your saved homes.');
        }
        $this->save($user, $listing);

        return back()->with('status', 'Saved. We will tell you if the price changes, an inspection is added or it sells.');
    }

    /** For buyers who tapped the heart before signing in: sign in, then the home is saved. */
    public function saveAndReturn(Request $request, string $listing): RedirectResponse
    {
        $home = $this->listing($listing);
        $this->save($this->user($request), $home);

        return redirect($this->listings->absoluteUrl($home))->with('status', 'Saved to your homes.');
    }

    public function update(Request $request, SavedHome $saved): RedirectResponse
    {
        $this->owned($request, $saved);
        $data = $request->validate(['notify' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:500']]);
        $saved->forceFill(['notify' => (bool) $data['notify'], 'note' => $data['note'] ?? null])->save();

        return back()->with('status', 'Saved.');
    }

    public function destroy(Request $request, SavedHome $saved): RedirectResponse
    {
        $this->owned($request, $saved);
        $saved->delete();

        return back()->with('status', 'Removed from your saved homes.');
    }

    private function save(User $user, Listing $listing): SavedHome
    {
        return SavedHome::query()->firstOrCreate(['user_id' => $user->id, 'listing_id' => $listing->id], [
            'notify' => true,
            'last_price' => $this->listings->price($listing),
            'last_status' => $listing->status->value,
        ]);
    }

    private function listing(string $publicId): Listing
    {
        abort_unless(preg_match('/^[0-9a-z]{26}$/', $publicId) === 1, 404);
        $listing = Listing::acrossAgencies()->where('public_id', $publicId)->whereIn('status', array_map(fn ($s) => $s->value, PublicListings::VISIBLE))->first();
        abort_if($listing === null, 404);

        return $listing;
    }

    private function owned(Request $request, SavedHome $saved): void
    {
        abort_unless($saved->user_id === $this->user($request)->id, 404);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
