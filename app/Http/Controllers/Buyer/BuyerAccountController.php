<?php

namespace App\Http\Controllers\Buyer;

use App\Domain\Buyer\BuyerHistory;
use App\Domain\Buyer\BuyerProfiles;
use App\Domain\Esign\Models\EnvelopeSigner;
use App\Domain\Identity\Area;
use App\Domain\Identity\AreaResolver;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Offer\Models\Offer;
use App\Domain\Vault\Models\DisclosureLink;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The buyer's account: their offers (with documents and contracts to sign), inspections and the
 * homes they asked about, and the ready-to-buy profile with its privacy controls.
 */
class BuyerAccountController extends Controller
{
    public function __construct(private readonly BuyerHistory $history, private readonly BuyerProfiles $profiles) {}

    public function offers(Request $request): Response
    {
        $user = $this->user($request);
        $this->history->claim($user);

        return Inertia::render('areas/buyer/offers', [
            'offers' => $this->history->offers($user)->map(fn (Offer $o) => [
                'id' => $o->id,
                'address' => $o->listing->displayAddress(),
                'price' => $o->current?->price_cents !== null ? '$'.number_format(intdiv((int) $o->current->price_cents, 100)) : null,
                'status' => $o->statusLabel(),
                'awaiting_you' => $o->isOpen() && $o->awaiting === 'buyer',
                'made' => $o->created_at?->setTimezone('Australia/Sydney')->format('j M Y'),
                'url' => '/offers/'.$o->token,
            ])->values(),
            'documents' => $this->history->disclosures($user)->map(fn (DisclosureLink $d) => [
                'id' => $d->id,
                'address' => $d->listing->displayAddress(),
                'sent' => $d->sent_at?->setTimezone('Australia/Sydney')->format('j M Y'),
                'opened' => $d->first_opened_at !== null,
                'url' => $d->expires_at === null || $d->expires_at->isFuture() ? $d->url() : null,
            ])->values(),
            'signing' => $this->history->signing($user)->map(fn (EnvelopeSigner $s) => [
                'id' => $s->id,
                'title' => $s->envelope->title,
                'address' => $s->envelope->listing->displayAddress(),
                'state' => match (true) {
                    $s->signed_at !== null => 'Signed',
                    $s->declined_at !== null => 'Declined',
                    $s->envelope->status === 'voided' => 'Cancelled by the sender',
                    default => 'Waiting for you to sign',
                },
                'url' => in_array($s->envelope->status, ['sent', 'completed'], true) ? $s->url() : null,
            ])->values(),
        ]);
    }

    public function inspections(Request $request): Response
    {
        $user = $this->user($request);
        $this->history->claim($user);
        $bookings = $this->history->bookings($user)->filter(fn (InspectionBooking $b) => $b->inspection?->listing !== null);

        return Inertia::render('areas/buyer/inspections', [
            'bookings' => $bookings->sortBy(fn (InspectionBooking $b) => $b->inspection?->starts_at)->map(fn (InspectionBooking $b) => [
                'id' => $b->id,
                'address' => $b->inspection?->listing?->displayAddress(),
                'when' => $b->inspection?->starts_at->setTimezone('Australia/Sydney')->format('l j F, g:ia'),
                'upcoming' => $b->inspection !== null && $b->inspection->ends_at->isFuture() && $b->status === 'booked' && $b->inspection->cancelled_at === null,
                'status' => match (true) {
                    $b->inspection?->cancelled_at !== null => 'Cancelled by the seller',
                    $b->status === 'cancelled' => 'You cancelled',
                    $b->status === 'attended' => 'You went',
                    $b->status === 'no_show' => 'Missed',
                    default => 'Booked',
                },
                'url' => '/inspection-bookings/'.$b->token,
                'calendar' => '/inspection-bookings/'.$b->token.'.ics',
            ])->values(),
            'enquiries' => $this->history->enquiries($user)->filter(fn ($e) => $e->listing !== null)->map(fn ($e) => [
                'id' => $e->id,
                'address' => $e->listing?->displayAddress(),
                'asked' => $e->received_at->setTimezone('Australia/Sydney')->format('j M Y'),
                'message' => $e->message !== null ? mb_strimwidth($e->message, 0, 160, '…') : null,
            ])->values(),
        ]);
    }

    public function ready(Request $request, AreaResolver $areas): Response
    {
        $user = $this->user($request);
        $profile = $this->profiles->for($user);

        return Inertia::render('areas/buyer/ready', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'mobile' => $profile->localMobile(),
                'mobile_verified' => $profile->mobile_verified_at !== null,
                'conveyancer_name' => (string) $profile->conveyancer_name,
                'conveyancer_email' => (string) $profile->conveyancer_email,
                'open_to_contact' => $profile->open_to_contact,
                'emails_stopped' => $profile->emails_stopped_at !== null,
            ],
            'badges' => $this->profiles->badges($user),
            'can_delete' => $areas->available($user) === [Area::Buyer],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'conveyancer_name' => ['nullable', 'string', 'max:190'],
            'conveyancer_email' => ['nullable', 'email:rfc', 'max:190'],
            'open_to_contact' => ['required', 'boolean'],
        ]);
        $this->profiles->update($this->user($request), [
            'conveyancer_name' => $data['conveyancer_name'] ?? null,
            'conveyancer_email' => isset($data['conveyancer_email']) ? mb_strtolower((string) $data['conveyancer_email']) : null,
            'open_to_contact' => (bool) $data['open_to_contact'],
        ]);

        return back()->with('status', 'Saved.');
    }

    public function mobileCode(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:32']]);
        $via = $this->profiles->sendMobileCode($this->user($request), (string) $data['phone']);

        return back()->with('status', $via === 'sms' ? 'We texted you a 6-digit code.' : 'We emailed you a 6-digit code.');
    }

    public function verifyMobile(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:32'], 'code' => ['required', 'digits:6']]);
        $this->profiles->verifyMobile($this->user($request), (string) $data['phone'], (string) $data['code']);

        return back()->with('status', 'Your mobile is confirmed.');
    }

    public function stopEmails(Request $request): RedirectResponse
    {
        $this->profiles->stopEmails($this->user($request));

        return back()->with('status', 'All alert emails have stopped. You can turn them back on here at any time.');
    }

    public function resumeEmails(Request $request): RedirectResponse
    {
        $this->profiles->resumeEmails($this->user($request));

        return back()->with('status', 'Emails are back on. Turn on the alerts you want under Alerts.');
    }

    public function export(Request $request): StreamedResponse
    {
        $data = $this->profiles->export($this->user($request));

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            'soldly-my-data-'.now()->format('Y-m-d').'.json',
            ['Content-Type' => 'application/json'],
        );
    }

    /** Deleting a buyer-only account: type the email to confirm (most buyers have no password). */
    public function destroy(Request $request, AreaResolver $areas): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($areas->available($user) === [Area::Buyer], 403);
        $data = $request->validate(['confirm_email' => ['required', 'string', 'max:190']]);
        if (mb_strtolower(trim((string) $data['confirm_email'])) !== mb_strtolower($user->email)) {
            throw ValidationException::withMessages(['confirm_email' => 'Type your email address exactly to confirm.']);
        }

        Auth::logout();
        $this->profiles->delete($user);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('status', 'Your account has been deleted.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
