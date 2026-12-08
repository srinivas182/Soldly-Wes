<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Shared\Consent\ConsentRecorder;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Domain\Valuation\Models\PropertyTrack;
use App\Domain\Valuation\Notifications\ConfirmPropertyTrack;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\HumanVerified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Track my property": sign up for a monthly estimate (double opt-in), confirm, and stop.
 */
class TrackController extends Controller
{
    public function store(Request $request, PriceEstimate $estimate, CurrentStorefront $storefront): RedirectResponse
    {
        abort_unless($estimate->storefront_id === $storefront->id(), 404);

        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'consent' => ['accepted'],
            'cf-turnstile-response' => [new HumanVerified($request->ip())],
        ], ['consent.accepted' => 'Tick the box to agree to monthly emails.']);

        $email = mb_strtolower((string) $data['email']);

        $track = PropertyTrack::query()
            ->where('email', $email)
            ->where('address_label', $estimate->address_label)
            ->where('storefront_id', $storefront->id())
            ->whereNull('stopped_at')
            ->first();

        if ($track === null) {
            $track = PropertyTrack::query()->create([
                'storefront_id' => $storefront->id(),
                'user_id' => $request->user() instanceof User ? $request->user()->id : null,
                'price_estimate_id' => $estimate->id,
                'email' => $email,
                'address_label' => $estimate->address_label,
                'address_ref' => $estimate->address_ref,
                'suburb_id' => $estimate->suburb_id,
                'property_type' => $estimate->property_type,
                'bedrooms' => $estimate->bedrooms,
                'bathrooms' => $estimate->bathrooms,
                'car_spaces' => $estimate->car_spaces,
                'token' => Str::random(48),
            ]);
        }

        if ($track->confirmed_at === null) {
            $track->notify(new ConfirmPropertyTrack);
        }

        // Same answer whether or not the address was already tracked, so nobody can tell
        // which emails are signed up.
        return back()->with('status', 'track-check-email');
    }

    public function confirm(string $token, ConsentRecorder $consents, Request $request): Response
    {
        $track = $this->track($token);

        if ($track->confirmed_at === null && $track->stopped_at === null) {
            $track->forceFill(['confirmed_at' => now(), 'next_send_at' => now()->addMonth()])->save();
            $consents->record('property_tracking', 'track_my_property', $request, $track->user_id, $track->email);
        }

        return Inertia::render('storefront/track-status', ['state' => $track->stopped_at === null ? 'confirmed' : 'stopped', 'address' => $track->address_label]);
    }

    public function stop(string $token, ConsentRecorder $consents): Response
    {
        $track = $this->track($token);

        if ($track->stopped_at === null) {
            $track->forceFill(['stopped_at' => now(), 'next_send_at' => null])->save();
            $consents->withdraw('property_tracking', null, $track->email);
        }

        return Inertia::render('storefront/track-status', ['state' => 'stopped', 'address' => $track->address_label]);
    }

    private function track(string $token): PropertyTrack
    {
        abort_unless(strlen($token) === 48, 404);

        return PropertyTrack::query()->where('token', $token)->firstOrFail();
    }
}
