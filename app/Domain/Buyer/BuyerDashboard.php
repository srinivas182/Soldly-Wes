<?php

namespace App\Domain\Buyer;

use App\Domain\Buyer\Models\BuyerInvitation;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Buyer\Models\MatchScore;
use App\Domain\Buyer\Models\SavedHome;
use App\Domain\Esign\Models\EnvelopeSigner;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Sales;
use App\Domain\Vault\Models\DisclosureLink;
use App\Http\Controllers\ConveyancerWorkspaceController;
use App\Models\User;

/**
 * The buyer's dashboard (mockup 05): "your next step" first, then new matches with their reasons,
 * homes sellers sent, saved homes with what changed, upcoming inspections, offers and where each
 * stands, documents and contracts, steps to settlement, and the ready-to-buy checklist.
 */
class BuyerDashboard
{
    private const TZ = 'Australia/Sydney';

    private ?User $user = null;

    public function __construct(
        private readonly BuyerHistory $history,
        private readonly BuyerProfiles $profiles,
        private readonly PublicListings $listings,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        $this->user = $user;
        $this->history->claim($user);
        $offers = $this->history->offers($user);
        $bookings = $this->history->bookings($user)->filter(fn (InspectionBooking $b) => $b->inspection !== null && $b->inspection->listing !== null
            && $b->status === 'booked' && $b->inspection->cancelled_at === null && $b->inspection->ends_at->isFuture())
            ->sortBy(fn (InspectionBooking $b) => $b->inspection?->starts_at)->values();
        $signing = $this->history->signing($user)->filter(fn (EnvelopeSigner $s) => $s->signed_at === null && $s->declined_at === null && $s->envelope->status === 'sent')->values();
        $documents = $this->history->disclosures($user)->filter(fn (DisclosureLink $d) => $d->expires_at === null || $d->expires_at->isFuture())->values();
        $invitations = BuyerInvitation::query()->where('user_id', $user->id)->whereIn('status', ['sent', 'opened'])
            ->where('sent_at', '>', now()->subDays(30))->with('listing')->latest('sent_at')->limit(6)->get()
            ->filter(fn (BuyerInvitation $i) => $i->listing !== null && in_array($i->listing->status, [ListingStatus::Active, ListingStatus::Draft, ListingStatus::PendingApproval], true))->values();
        $saved = SavedHome::query()->where('user_id', $user->id)->with('listing')->latest('updated_at')->get()->filter(fn (SavedHome $s) => $s->listing !== null)->values();
        $sales = $this->sales($offers->pluck('id')->all());
        $readiness = $this->readiness($user);

        return [
            'next' => $this->nextSteps($offers, $bookings, $signing, $documents, $invitations, $readiness),
            'matches' => $this->matches($user, array_values(array_map('intval', $saved->pluck('listing_id')->all()))),
            'homes_for_you' => $invitations->map(fn (BuyerInvitation $i) => [
                'kind' => $i->kind,
                'suburb' => $i->listing?->suburb_name,
                'reasons' => array_slice($i->reasons ?? [], 0, 3),
                'url' => $i->url(),
                'new' => $i->opened_at === null,
            ])->all(),
            'saved' => $saved->take(4)->map(fn (SavedHome $s) => [
                'address' => $s->listing?->displayAddress(),
                'price' => $s->listing !== null ? $this->listings->price($s->listing) : null,
                'status' => $s->listing?->status->label(),
                'change' => $s->last_change,
                'url' => $s->listing !== null ? $this->listings->absoluteUrl($s->listing) : null,
            ])->all(),
            'saved_count' => $saved->count(),
            'inspections' => $bookings->take(3)->map(fn (InspectionBooking $b) => [
                'address' => $b->inspection?->listing?->displayAddress(),
                'when' => $b->inspection?->starts_at->setTimezone(self::TZ)->format('D j M, g:ia'),
                'calendar' => '/inspection-bookings/'.$b->token.'.ics',
                'url' => '/inspection-bookings/'.$b->token,
            ])->all(),
            'offers' => $offers->take(4)->map(fn (Offer $o) => [
                'address' => $o->listing?->displayAddress(),
                'status' => $o->statusLabel(),
                'your_turn' => $o->isOpen() && $o->awaiting === 'buyer',
                'url' => '/offers/'.$o->token,
            ])->all(),
            'paperwork' => ['to_sign' => $signing->count(), 'documents' => $documents->count()],
            'settlement' => $sales,
            'readiness' => $readiness,
            'searches' => BuyerSearch::query()->where('user_id', $user->id)->live()->count(),
        ];
    }

    /**
     * New homes for the buyer's live searches, strongest first; saved homes are left out.
     *
     * @param  list<int>  $savedIds
     * @return list<array<string, mixed>>
     */
    private function matches(User $user, array $savedIds): array
    {
        $rows = MatchScore::query()
            ->where('user_id', $user->id)
            ->whereNotIn('listing_id', $savedIds)
            ->whereHas('search', fn ($q) => $q->live())
            ->with(['listing.photos'])
            ->orderByDesc('score')->orderByDesc('computed_at')
            ->limit(40)->get()
            ->unique('listing_id')
            ->filter(fn (MatchScore $m) => $m->listing !== null && $m->listing->status === ListingStatus::Active)
            ->take(9);

        return array_values($rows->map(function (MatchScore $m) {
            /** @var Listing $listing */
            $listing = $m->listing;

            return [
                ...$this->listings->card($listing),
                'id' => $listing->public_id,
                'score' => $m->score,
                'strength' => $m->score >= 70 ? 'Strong match' : ($m->score >= 50 ? 'Good match' : 'Partial match'),
                'reasons' => array_slice($m->reasons ?? [], 0, 3),
                'link' => $this->listings->absoluteUrl($listing),
                'new' => $listing->listed_at !== null && $listing->listed_at->isAfter(now()->subDays(7)),
            ];
        })->all());
    }

    /**
     * Steps to settlement for homes the buyer is buying.
     *
     * @param  array<int, int>  $offerIds
     * @return list<array<string, mixed>>
     */
    private function sales(array $offerIds): array
    {
        if ($offerIds === []) {
            return [];
        }

        return array_values(Sale::query()->whereIn('offer_id', $offerIds)->whereNotIn('status', ['fell_through'])->with(['listing', 'offer'])->latest('id')->get()
            ->map(function (Sale $sale) {
                $steps = ConveyancerWorkspaceController::milestones($sale->milestones()->get(), Sales::steps($sale));
                $done = count(array_filter($steps, fn ($s) => $s['done_at'] !== null));
                $next = collect($steps)->first(fn ($s) => $s['done_at'] === null);

                return [
                    'address' => $sale->listing->displayAddress(),
                    'status' => Sale::STATUSES[$sale->status] ?? $sale->status,
                    'done' => $done,
                    'total' => count($steps),
                    'next' => $next === null ? null : [
                        'label' => $next['label'],
                        'due' => $next['due_at'] !== null ? now()->parse($next['due_at'])->setTimezone(self::TZ)->format('j M') : null,
                    ],
                    'url' => $sale->offer !== null ? '/offers/'.$sale->offer->token : null,
                ];
            })->all());
    }

    /**
     * The ready-to-buy checklist, with what each item gets the buyer.
     *
     * @return list<array{key: string, label: string, done: bool, why: string, url: string}>
     */
    public function readiness(User $user): array
    {
        $profile = $this->profiles->for($user);
        $badges = $this->profiles->badges($user);

        return [
            ['key' => 'search', 'label' => 'Save a search', 'done' => BuyerSearch::query()->where('user_id', $user->id)->live()->exists(),
                'why' => 'Hear about matching homes the moment they are listed.', 'url' => '/buyer/alerts'],
            ['key' => 'mobile', 'label' => 'Confirm your mobile', 'done' => $profile->mobile_verified_at !== null,
                'why' => 'No code to enter when you make an offer.', 'url' => '/buyer/ready'],
            ['key' => 'id', 'label' => 'Verify your ID', 'done' => $badges['id'] !== null,
                'why' => 'Sellers see "ID verified" on your offers for a year.', 'url' => '/buyer/ready'],
            ['key' => 'finance', 'label' => 'Add your pre-approval', 'done' => $badges['finance'] !== null,
                'why' => 'Sellers see a finance badge, never the letter.', 'url' => '/buyer/ready'],
            ['key' => 'conveyancer', 'label' => 'Choose a conveyancer', 'done' => $profile->conveyancer_name !== null && $profile->conveyancer_name !== '',
                'why' => 'Filled into your offers so the sale moves quickly.', 'url' => '/buyer/ready'],
        ];
    }

    /**
     * "Your next step": the most urgent things first, at most three.
     *
     * @param  iterable<Offer>  $offers
     * @param  iterable<InspectionBooking>  $bookings
     * @param  iterable<EnvelopeSigner>  $signing
     * @param  iterable<DisclosureLink>  $documents
     * @param  iterable<BuyerInvitation>  $invitations
     * @param  list<array{key: string, label: string, done: bool, why: string, url: string}>  $readiness
     * @return list<array{text: string, url: string, tone: string}>
     */
    private function nextSteps(iterable $offers, iterable $bookings, iterable $signing, iterable $documents, iterable $invitations, array $readiness): array
    {
        $steps = [];
        foreach ($offers as $offer) {
            if ($offer->isOpen() && $offer->awaiting === 'buyer') {
                $steps[] = [0, "The seller answered your offer on {$offer->listing?->displayAddress()}. Your turn.", '/offers/'.$offer->token, 'orange'];
            }
        }
        foreach ($documents as $document) {
            if ($document->first_opened_at === null) {
                $steps[] = [1, "Read the documents for {$document->listing->displayAddress()} before you sign", $document->url(), 'orange'];
            }
        }
        foreach ($signing as $signer) {
            $steps[] = [1, "Sign the {$signer->envelope->title} for {$signer->envelope->listing->displayAddress()}", $signer->url(), 'orange'];
        }
        foreach ($bookings as $booking) {
            $start = $booking->inspection?->starts_at;
            if ($start !== null && $start->isBefore(now()->addHours(48))) {
                $local = $start->copy()->setTimezone(self::TZ);
                $day = $local->isSameDay(now()->setTimezone(self::TZ)) ? 'today' : ($local->isSameDay(now()->setTimezone(self::TZ)->addDay()) ? 'tomorrow' : $local->format('l'));
                $steps[] = [2, "Inspection {$day} at {$local->format('g:ia')}: {$booking->inspection->listing?->displayAddress()}", '/inspection-bookings/'.$booking->token, 'blue'];
            }
        }
        $expiry = $this->financeExpiry();
        if ($expiry !== null) {
            $steps[] = [2, $expiry, '/buyer/ready', 'orange'];
        }
        foreach ($invitations as $invitation) {
            if ($invitation->opened_at === null) {
                $steps[] = [3, $invitation->kind === 'preview' ? "A seller in {$invitation->listing?->suburb_name} is showing you their home before it lists" : "A seller in {$invitation->listing?->suburb_name} sent you their home", $invitation->url(), 'green'];
            }
        }
        foreach ($readiness as $item) {
            if (! $item['done']) {
                $steps[] = [4, "{$item['label']}: {$item['why']}", $item['url'], 'gray'];
                break;
            }
        }
        usort($steps, fn ($a, $b) => $a[0] <=> $b[0]);

        return array_map(fn ($s) => ['text' => $s[1], 'url' => $s[2], 'tone' => $s[3]], array_slice($steps, 0, 3));
    }

    private function financeExpiry(): ?string
    {
        if ($this->user === null) {
            return null;
        }
        $expires = $this->profiles->financeExpiry($this->user);
        if ($expires === null || $expires->isAfter(now()->addDays(14))) {
            return null;
        }
        $days = (int) max(0, now()->startOfDay()->diffInDays($expires->copy()->startOfDay()));

        return $days === 0 ? 'Your pre-approval expires today. Ask your lender to extend it.' : "Your pre-approval expires in {$days} ".($days === 1 ? 'day' : 'days').'. Ask your lender to extend it.';
    }
}
