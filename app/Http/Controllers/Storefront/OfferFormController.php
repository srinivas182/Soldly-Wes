<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Buyer\Models\BuyerProfile;
use App\Domain\Contact\Phone;
use App\Domain\Inspection\MobileVerification;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\OfferVersion;
use App\Domain\Offer\Offers;
use App\Domain\Offer\OfferTerms;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Make an offer" on a listing: a two-minute form on a phone, with the buyer's mobile confirmed by
 * a code and the state's rules in plain words before they send it.
 */
class OfferFormController extends Controller
{
    public function __construct(private readonly PublicListings $listings, private readonly CurrentStorefront $current) {}

    public function create(Request $request, string $slug): Response
    {
        $listing = $this->listing($slug);
        $settings = ListingOfferSettings::for($listing->id);
        $page = $this->listings->page($listing);
        $sealed = Offers::sealedUntil($listing);

        return Inertia::render('storefront/make-offer', [
            'listing' => [
                'address' => $listing->displayAddress(),
                'url' => $this->listings->path($listing),
                'price' => $this->listings->price($listing),
                'sale_method' => $listing->sale_method?->label(),
                'photo' => $page['photos'][0]['src'] ?? null,
            ],
            'closed' => Offers::closedReason($listing),
            'notices' => [
                'general' => (string) config('offers.general'),
                'state' => config('offers.states.'.strtoupper((string) $listing->state)),
                'transparency' => match ($settings->transparency) {
                    'rank' => 'The seller has chosen to tell each buyer whether their offer is currently the highest. Amounts are not shown.',
                    'highest' => 'The seller has chosen to show the highest offer price to buyers who have made an offer. Your name is never shown.',
                    default => 'Other buyers will not see your offer.',
                },
                'sealed' => $sealed !== null ? 'Offers are sealed until '.$sealed->copy()->setTimezone('Australia/Sydney')->format('l j F, g:ia').'. The seller sees them after that.' : null,
                'vendor_instruction' => $listing->sale_method?->value === 'auction' && ($settings->vendor_instructions['not_pre_auction'] ?? false)
                    ? 'The seller has asked in writing not to be told about offers before the auction. Your offer is recorded, and the agent will contact you.'
                    : null,
                'require_id' => $settings->require_id_to_offer ? 'offer' : ($settings->require_id ? 'accept' : null),
            ],
            'conditions' => OfferVersion::CONDITIONS,
            'prefill' => $this->prefill($request, $listing),
        ]);
    }

    /** A code to the buyer's mobile before they send an offer. */
    public function code(Request $request, string $slug, MobileVerification $verification): RedirectResponse
    {
        $this->listing($slug);
        $data = $request->validate(['phone' => ['required', 'string', 'max:32'], 'email' => ['nullable', 'email', 'max:190']]);
        $via = $verification->send((string) $data['phone'], $data['email'] ?? null);

        return back()->with('inspection_code_sent', $via);
    }

    public function store(Request $request, string $slug, MobileVerification $verification, Offers $offers): RedirectResponse
    {
        $listing = $this->listing($slug);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['required', 'string', 'max:32'],
            'code' => [$this->mobileConfirmed($request) ? 'nullable' : 'required', 'digits:6'],
            'understood' => ['accepted'],
            'website' => ['nullable', 'max:0'],
            ...OfferTerms::rules(),
        ], ['understood.accepted' => 'Please confirm you have read how offers work.', 'price.min' => 'Enter your offer in dollars.']);
        $confirmed = $this->mobileConfirmed($request, (string) $data['phone']);
        if (! $confirmed && ! $verification->check((string) $data['phone'], (string) ($data['code'] ?? ''))) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }
        $offer = $offers->submit($listing, OfferTerms::from($data), ['name' => (string) $data['name'], 'email' => (string) $data['email'], 'phone' => (string) $data['phone']], 'web', null, true);

        return redirect('/offers/'.$offer->token)->with('status', 'Your offer has been sent. We have emailed you a copy and this link.');
    }

    /**
     * Details for the form: the signed-in buyer's ready-to-buy profile (Sprint 9.1), or the buyer's
     * inspection when they came from the thank-you email.
     *
     * @return array{name: string, email: string, phone: string, conveyancer: string, mobile_confirmed: bool}
     */
    private function prefill(Request $request, Listing $listing): array
    {
        $user = $request->user();
        if ($user instanceof User) {
            $profile = BuyerProfile::query()->where('user_id', $user->id)->first();

            return [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $profile?->localMobile() ?? '',
                'conveyancer' => trim(($profile?->conveyancer_name ?? '').($profile?->conveyancer_email ? ' ('.$profile->conveyancer_email.')' : '')),
                'mobile_confirmed' => $profile?->verifiedMobile() !== null,
            ];
        }

        $token = (string) $request->query('a', '');
        $attendance = strlen($token) === 40 ? InspectionAttendance::query()->with('contact')->where('feedback_token', $token)->where('listing_id', $listing->id)->first() : null;
        $contact = $attendance?->contact;

        return ['name' => (string) $contact?->name, 'email' => (string) $contact?->email, 'phone' => (string) ($contact?->mobile !== null ? '0'.substr($contact->mobile, 3) : ''), 'conveyancer' => '', 'mobile_confirmed' => false];
    }

    /** A signed-in buyer whose profile mobile is confirmed needs no code, if they use that mobile. */
    private function mobileConfirmed(Request $request, ?string $phone = null): bool
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return false;
        }
        $mobile = BuyerProfile::query()->where('user_id', $user->id)->first()?->verifiedMobile();
        $phone ??= (string) $request->input('phone', '');

        return $mobile !== null && Phone::normalise($phone) === $mobile;
    }

    private function listing(string $slug): Listing
    {
        $storefront = $this->current->get();
        abort_if($storefront === null, 404);
        $listing = $this->listings->find($storefront, $slug);
        abort_if($listing === null || ! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true), 404);

        return $listing;
    }
}
