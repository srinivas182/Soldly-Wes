<?php

namespace App\Domain\Offer;

use App\Domain\Contact\Contacts;
use App\Domain\Inbox\Inbox;
use App\Domain\Inspection\BuyerMessages;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferResponse;
use App\Domain\Offer\Models\OfferRound;
use App\Domain\Offer\Notifications\OfferForVendor;
use App\Domain\Offer\Notifications\OfferReceived;
use App\Domain\Offer\Notifications\OfferRoundClosed;
use App\Domain\Offer\Notifications\OfferSentToBuyer;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Verification\BuyerIdentity;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The offers room: answering offers (accept, counter, decline, defer), best and final, what buyers
 * may see of other offers, the vendor's access on agency listings, and each state's rules. Every
 * answer is kept, so the register always shows the full history.
 *
 * @phpstan-import-type Terms from Offers
 */
class OfferRoom
{
    public function __construct(
        private readonly Offers $offers,
        private readonly Inbox $inbox,
        private readonly Contacts $contacts,
        private readonly BuyerMessages $messages,
        private readonly Outbox $outbox,
        private readonly AuditLogger $audit,
    ) {}

    /** The seller, agent or vendor accepts the buyer's offer (subject to contract). */
    public function accept(Offer $offer, string $role, ?User $by): void
    {
        $this->ensureAwaitingSeller($offer);
        $this->ensureVisible($offer);
        $this->ensureIdentity($offer);
        $this->finishAccepted($offer, $role, $by);
        $this->messages->email($offer->contact ?? throw ValidationException::withMessages(['offer' => 'The buyer is no longer on file.']), new OfferSentToBuyer($offer, 'accepted', $this->nextSteps($offer)));
    }

    /** The buyer accepts the seller's counter-offer. */
    public function buyerAccept(Offer $offer): void
    {
        if ($offer->status !== 'countered' || $offer->awaiting !== 'buyer') {
            throw ValidationException::withMessages(['offer' => 'There is no counter-offer to accept.']);
        }
        $this->ensureIdentity($offer);
        $this->finishAccepted($offer, 'buyer', null);
        $this->tellSeller($offer, 'accepted');
    }

    public function decline(Offer $offer, string $role, ?User $by, ?string $reason): ?string
    {
        $this->ensureAwaitingSeller($offer);
        $offer->forceFill(['status' => 'declined', 'awaiting' => 'none', 'decided_at' => now()])->save();
        $this->record($offer, 'decline', $role, $by, $reason);
        $this->outbox->record('offer', $offer->id, 'offer.declined', ['listing_id' => $offer->listing_id], $offer->agency_id);
        if ($offer->contact !== null) {
            $this->messages->email($offer->contact, new OfferSentToBuyer($offer, 'declined', $reason !== null && trim($reason) !== '' ? 'The seller said: '.trim($reason) : null));
        }

        return $this->checkVictorianPrice($offer);
    }

    /**
     * New terms back to the buyer.
     *
     * @param  Terms  $terms
     */
    public function counter(Offer $offer, array $terms, string $role, ?User $by): void
    {
        $this->ensureAwaitingSeller($offer);
        $this->ensureVisible($offer);
        $current = $offer->current;
        // A counter keeps the buyer's own details: names and conveyancer.
        $terms['buyer_names'] = $current->buyer_names ?? [];
        $terms['conveyancer'] = $current?->conveyancer;
        $version = $this->offers->addVersion($offer, $terms, $role, $by);
        $offer->forceFill(['status' => 'countered', 'awaiting' => 'buyer', 'deferred_at' => null])->save();
        $this->record($offer, 'counter', $role, $by, null, $version->id);
        $this->outbox->record('offer', $offer->id, 'offer.countered', ['listing_id' => $offer->listing_id], $offer->agency_id);
        $contact = $offer->contact;
        if ($contact !== null) {
            $this->messages->email($contact, new OfferSentToBuyer($offer, 'countered', 'The seller\'s terms: '.$this->offers->summary($offer->refresh()).'. You can accept them, offer different terms or decline.'));
            $this->messages->text($contact, $offer->conversation, 'The seller countered your offer on '.($offer->listing?->displayAddress() ?? 'the property').': '.Offers::link($offer), urgent: true);
        }
    }

    /** The buyer declines the seller's counter-offer. */
    public function buyerDecline(Offer $offer): void
    {
        if ($offer->status !== 'countered') {
            throw ValidationException::withMessages(['offer' => 'There is no counter-offer to decline.']);
        }
        $offer->forceFill(['status' => 'declined', 'awaiting' => 'none', 'decided_at' => now()])->save();
        $this->record($offer, 'decline', 'buyer', null, null);
        $this->outbox->record('offer', $offer->id, 'offer.declined', ['listing_id' => $offer->listing_id, 'by' => 'buyer'], $offer->agency_id);
        $this->tellSeller($offer, 'declined');
    }

    public function defer(Offer $offer, bool $defer, string $role, ?User $by): void
    {
        if (! $offer->isOpen()) {
            throw ValidationException::withMessages(['offer' => 'Only open offers can be put aside.']);
        }
        $offer->forceFill(['deferred_at' => $defer ? now() : null])->save();
        $this->record($offer, $defer ? 'defer' : 'undefer', $role, $by, null);
    }

    /** An accepted offer fell over before exchange: the listing goes back on the market. */
    public function fellThrough(Offer $offer, string $role, ?User $by, string $reason, bool $tellOthers): void
    {
        if ($offer->status !== 'accepted') {
            throw ValidationException::withMessages(['offer' => 'Only an accepted offer can fall through.']);
        }
        $listing = $offer->listing;
        $offer->forceFill(['status' => 'fell_through', 'awaiting' => 'none'])->save();
        $this->record($offer, 'fell_through', $role, $by, $reason);
        $this->outbox->record('offer', $offer->id, 'offer.fell_through', ['listing_id' => $offer->listing_id], $offer->agency_id);
        if ($listing !== null && $listing->status === ListingStatus::UnderOffer) {
            $listing->moveTo(ListingStatus::Active);
            $this->audit->log('listing.status_changed', $listing, ['status' => 'under_offer'], ['status' => 'active', 'reason' => 'offer fell through'], $by);
        }
        $others = $this->openOffers($offer->listing_id)->where('id', '!=', $offer->id);
        Offer::query()->whereIn('id', $others->pluck('id'))->update(['deferred_at' => null]);
        if ($tellOthers) {
            foreach ($others as $other) {
                if ($other->contact !== null) {
                    $this->messages->email($other->contact, new OfferSentToBuyer($other, 'new_offer', 'The sale that was agreed has fallen through, and the seller is considering offers again. Your offer is still with them; you can update it from this link.'));
                }
            }
        }
    }

    /** Ask every buyer with an open offer for their best and final by a deadline. */
    public function startRound(Listing $listing, Carbon $deadline, bool $sealed, ?string $message, ?User $by): OfferRound
    {
        if ($deadline->lte(now()->addHour())) {
            throw ValidationException::withMessages(['deadline' => 'Give buyers at least an hour.']);
        }
        $open = $this->openOffers($listing->id);
        if ($open->isEmpty()) {
            throw ValidationException::withMessages(['deadline' => 'There are no open offers to ask.']);
        }
        $round = DB::transaction(function () use ($listing, $deadline, $sealed, $message, $by, $open): OfferRound {
            OfferRound::query()->where('listing_id', $listing->id)->whereNull('closed_at')->update(['closed_at' => now()]);
            $round = OfferRound::query()->create(['listing_id' => $listing->id, 'deadline' => $deadline, 'sealed' => $sealed, 'message' => $message, 'created_by' => $by?->id]);
            Offer::query()->whereIn('id', $open->pluck('id'))->update(['offer_round_id' => $round->id, 'final_confirmed_at' => null]);

            return $round;
        });
        $when = $deadline->copy()->setTimezone('Australia/Sydney')->format('l j F, g:ia');
        foreach ($open as $offer) {
            $contact = $offer->contact;
            if ($contact !== null) {
                $note = "The seller is asking every buyer for their best and final offer by {$when}. Confirm your offer as it stands, or improve it, from this link.".($message !== null && trim($message) !== '' ? ' The seller adds: '.trim($message) : '');
                $this->messages->email($contact, new OfferSentToBuyer($offer, 'best_and_final', $note));
                $this->messages->text($contact, $offer->conversation, 'Best and final offers for '.$listing->displayAddress()." by {$when}: ".Offers::link($offer), urgent: true);
            }
        }
        $this->audit->log('offers.best_and_final', $listing, [], ['deadline' => $deadline->toIso8601String(), 'sealed' => $sealed, 'buyers' => $open->count()], $by);

        return $round;
    }

    /** The buyer says their offer stands as their best and final. */
    public function confirmFinal(Offer $offer): void
    {
        $round = $offer->offer_round_id !== null ? OfferRound::query()->find($offer->offer_round_id) : null;
        if ($round === null || ! $round->isRunning() || ! $offer->isOpen()) {
            throw ValidationException::withMessages(['offer' => 'There is no best-and-final round open for this offer.']);
        }
        $offer->forceFill(['final_confirmed_at' => now()])->save();
        $this->record($offer, 'confirm_final', 'buyer', null, null);
    }

    /** Every few minutes: rounds past their deadline close, and the seller is told the offers are open to view. */
    public function closeDueRounds(): int
    {
        $count = 0;
        OfferRound::query()->whereNull('closed_at')->where('deadline', '<=', now())->each(function (OfferRound $round) use (&$count): void {
            $round->forceFill(['closed_at' => now()])->save();
            $offer = Offer::query()->with(['conversation', 'listing', 'contact'])->where('offer_round_id', $round->id)->first();
            $conversation = $offer?->conversation;
            if ($offer !== null && $conversation !== null) {
                $recipients = $this->inbox->recipients($conversation);
                if ($recipients->isNotEmpty()) {
                    Notification::send($recipients, new OfferRoundClosed($offer->listing?->displayAddress() ?? 'your listing', Offer::query()->where('offer_round_id', $round->id)->whereIn('status', Offer::OPEN)->count()));
                }
            }
            $count++;
        });

        return $count;
    }

    /** Are this listing's offer terms hidden from the seller right now (tender closing date or sealed round)? */
    public static function sealed(Listing $listing): ?Carbon
    {
        $tender = Offers::sealedUntil($listing);
        if ($tender !== null) {
            return $tender;
        }
        $round = OfferRound::query()->where('listing_id', $listing->id)->whereNull('closed_at')->where('sealed', true)->where('deadline', '>', now())->latest('id')->first();

        return $round?->deadline;
    }

    /** Offers that count for transparency: the buyer's mobile was verified, or they confirmed an entered offer. */
    public static function counts(Offer $offer): bool
    {
        return $offer->mobile_verified_at !== null || ($offer->source === 'entered' && $offer->buyer_confirmed_at !== null);
    }

    /**
     * What this buyer may see of the competition, as the seller chose.
     *
     * @return array{mode: string, text: string|null}
     */
    public function standing(Offer $offer): array
    {
        $listing = $offer->listing;
        $mode = ListingOfferSettings::for($offer->listing_id)->transparency;
        if ($mode === 'hidden' || ! $offer->isOpen() || $listing === null || self::sealed($listing) !== null) {
            return ['mode' => $mode, 'text' => null];
        }
        $highest = $this->openOffers($offer->listing_id)->filter(fn (Offer $o) => self::counts($o))
            ->sortByDesc(fn (Offer $o) => $o->current->price_cents ?? 0)->first();
        if ($highest === null || $highest->current === null) {
            return ['mode' => $mode, 'text' => null];
        }
        $mine = $offer->current->price_cents ?? 0;
        $top = $highest->current->price_cents;
        if ($mode === 'rank') {
            return ['mode' => $mode, 'text' => $mine >= $top ? 'Your offer is currently the highest.' : 'Your offer is not currently the highest.'];
        }

        return ['mode' => $mode, 'text' => ($mine >= $top ? 'Your offer is currently the highest' : 'The highest offer is currently').': '.$highest->current->priceText().'.'];
    }

    public function setTransparency(Listing $listing, string $mode, User $by): void
    {
        $settings = ListingOfferSettings::for($listing->id);
        $old = $settings->transparency;
        if ($old === $mode) {
            return;
        }
        $settings->fill(['transparency' => $mode])->save();
        $this->audit->log('offers.transparency_changed', $listing, ['transparency' => $old], ['transparency' => $mode], $by);
        $text = match ($mode) {
            'rank' => 'From now on, the seller will tell each buyer whether their offer is currently the highest. Amounts are not shown.',
            'highest' => 'From now on, buyers with an offer can see the highest offer price. Names are never shown.',
            default => 'From now on, buyers will not see anything about other offers.',
        };
        foreach ($this->openOffers($listing->id) as $offer) {
            if ($offer->contact !== null) {
                $this->messages->email($offer->contact, new OfferSentToBuyer($offer, 'lapsed', $text));
            }
        }
    }

    /**
     * NSW requires (and other sellers can choose) telling earlier buyers when a new offer arrives.
     * The amount is never shared.
     */
    public function tellEarlierBuyers(Offer $offer): int
    {
        $listing = $offer->listing;
        if ($listing === null) {
            return 0;
        }
        $nswAgency = $listing->agency_id !== null && strtoupper((string) $listing->state) === 'NSW';
        if (! $nswAgency && ! ListingOfferSettings::for($listing->id)->notify_earlier) {
            return 0;
        }
        $note = strtoupper((string) $listing->state) === 'NSW'
            ? 'Another buyer has made an offer. You can make further offers until contracts are exchanged.'
            : 'Another buyer has made an offer. You can update your offer at any time until the seller accepts one.';
        $told = 0;
        foreach ($this->openOffers($listing->id)->where('id', '!=', $offer->id)->where('contact_id', '!=', $offer->contact_id) as $earlier) {
            if ($earlier->created_at->lte($offer->created_at) && $earlier->contact !== null) {
                $this->messages->email($earlier->contact, new OfferSentToBuyer($earlier, 'new_offer', $note));
                $told++;
            }
        }

        return $told;
    }

    /**
     * Agency listings: the vendor's details and how they respond. The vendor gets a secure link.
     *
     * @param  array{name: string, email: string, phone?: string|null, mode: string, not_pre_auction?: bool, below?: int|null, how?: string|null}  $data
     */
    public function setVendor(Listing $listing, array $data, User $by): ListingOfferSettings
    {
        $settings = ListingOfferSettings::for($listing->id);
        $contact = $this->contacts->match(Inbox::ownerFor($listing), $data['name'], $data['email'], $data['phone'] ?? null, 'vendor', 'vendor');
        $instructions = array_filter([
            'not_pre_auction' => (bool) ($data['not_pre_auction'] ?? false),
            'below_cents' => isset($data['below']) && $data['below'] > 0 ? $data['below'] * 100 : null,
        ]);
        $isNew = $settings->vendor_contact_id !== $contact->id || $settings->vendor_token === null;
        $settings->fill([
            'vendor_contact_id' => $contact->id,
            'vendor_token' => $isNew ? Str::random(40) : $settings->vendor_token,
            'vendor_mode' => $data['mode'],
            'vendor_instructions' => $instructions === [] ? null : $instructions + ['given_at' => now()->toIso8601String(), 'how' => $data['how'] ?? null, 'recorded_by' => $by->name],
        ])->save();
        $this->audit->log('offers.vendor_set', $listing, [], ['mode' => $data['mode'], 'instructions' => $instructions], $by);
        if ($isNew) {
            $this->messages->email($contact, new OfferForVendor($listing, $settings->vendor_token ?? '', null));
        }

        return $settings;
    }

    /** Every offer goes to the vendor (Victoria requires it), unless their written instructions say otherwise. */
    public function passToVendor(Offer $offer): bool
    {
        $listing = $offer->listing;
        $settings = ListingOfferSettings::for($offer->listing_id);
        $vendor = $settings->vendor;
        if ($listing === null || $listing->agency_id === null || $vendor === null || $settings->vendor_token === null) {
            return false;
        }
        $rules = $settings->vendor_instructions ?? [];
        if (($rules['not_pre_auction'] ?? false) && $listing->sale_method === SaleMethod::Auction) {
            return false;
        }
        if (isset($rules['below_cents']) && ($offer->current->price_cents ?? 0) < (int) $rules['below_cents']) {
            return false;
        }
        $this->messages->email($vendor, new OfferForVendor($listing, $settings->vendor_token, $offer));

        return true;
    }

    /** When a listing is sold or taken off the market, open offers lapse and buyers are told. */
    public function lapseOpenOffers(Listing $listing, string $why): int
    {
        $count = 0;
        foreach (Offer::query()->with(['contact', 'current', 'listing'])->where('listing_id', $listing->id)->whereIn('status', Offer::OPEN)->get() as $offer) {
            $offer->forceFill(['status' => 'lapsed', 'awaiting' => 'none', 'decided_at' => now()])->save();
            if ($offer->contact !== null) {
                $this->messages->email($offer->contact, new OfferSentToBuyer($offer, 'lapsed', $why));
            }
            $count++;
        }

        return $count;
    }

    /**
     * Victoria: once the seller rejects a written offer, the advertised price can't be lower than it.
     * Returns the warning to show, and for agencies records the update as due within one business day.
     */
    public function checkVictorianPrice(Offer $offer): ?string
    {
        $listing = $offer->listing;
        $price = $offer->current->price_cents ?? 0;
        if ($listing === null || strtoupper((string) $listing->state) !== 'VIC' || $listing->price_min === null || $price <= $listing->price_min * 100) {
            return null;
        }
        $settings = ListingOfferSettings::for($listing->id);
        $settings->fill(['price_update_cents' => max($price, (int) $settings->price_update_cents), 'price_update_due_at' => $settings->price_update_due_at ?? self::nextBusinessDay()])->save();
        $text = 'In Victoria the advertised price cannot be lower than a written offer the seller has rejected. Update the price to at least $'.number_format(intdiv($price, 100));

        return $listing->agency_id !== null ? $text.' within one business day.' : $text.'.';
    }

    /** Victoria: update the advertised price after a rejected offer; the portals follow. */
    public function updatePrice(Listing $listing, int $min, ?int $max, string $display, User $by): void
    {
        if ($max !== null && ($max < $min || $max > (int) floor($min * 1.1))) {
            throw ValidationException::withMessages(['price_max' => 'A price range can be at most 10% wide.']);
        }
        $settings = ListingOfferSettings::for($listing->id);
        if ($settings->price_update_cents !== null && $min * 100 < $settings->price_update_cents) {
            throw ValidationException::withMessages(['price_min' => 'The price must be at least $'.number_format(intdiv($settings->price_update_cents, 100)).', the highest written offer the seller rejected.']);
        }
        $old = ['price_min' => $listing->price_min, 'price_max' => $listing->price_max, 'price_display' => $listing->price_display];
        $listing->forceFill(['price_min' => $min, 'price_max' => $max, 'price_display' => $display])->save();
        $settings->fill(['price_update_due_at' => null])->save();
        $this->audit->log('listing.price_updated', $listing, $old, ['price_min' => $min, 'price_max' => $max, 'price_display' => $display], $by);
    }

    /**
     * @return Collection<int, Offer>
     */
    public function openOffers(int $listingId): Collection
    {
        return Offer::query()->visible()->with(['contact', 'current', 'conversation', 'listing'])->where('listing_id', $listingId)->whereIn('status', Offer::OPEN)->orderBy('id')->get();
    }

    public static function nextBusinessDay(): Carbon
    {
        $day = now('Australia/Sydney')->addDay();
        while ($day->isWeekend()) {
            $day->addDay();
        }

        return $day->endOfDay()->utc();
    }

    private function finishAccepted(Offer $offer, string $role, ?User $by): void
    {
        $listing = $offer->listing;
        DB::transaction(function () use ($offer, $role, $by, $listing): void {
            $offer->forceFill(['status' => 'accepted', 'awaiting' => 'none', 'decided_at' => now(), 'deferred_at' => null])->save();
            $this->record($offer, 'accept', $role, $by, null);
            $this->outbox->record('offer', $offer->id, 'offer.accepted', ['listing_id' => $offer->listing_id, 'by' => $role], $offer->agency_id);
            if ($listing !== null && $listing->status === ListingStatus::Active) {
                $listing->moveTo(ListingStatus::UnderOffer);
                $this->audit->log('listing.status_changed', $listing, ['status' => 'active'], ['status' => 'under_offer', 'offer' => $offer->id], $by);
            }
        });
        foreach ($this->openOffers($offer->listing_id)->where('id', '!=', $offer->id) as $other) {
            $other->forceFill(['deferred_at' => now()])->save();
            if ($other->contact !== null) {
                $this->messages->email($other->contact, new OfferSentToBuyer($other, 'lapsed', 'The seller has accepted another offer, subject to a signed contract. Your offer stays with them as a backup unless you withdraw it.'));
            }
        }
    }

    private function nextSteps(Offer $offer): string
    {
        $state = strtoupper((string) $offer->listing?->state);

        return $state === 'WA'
            ? 'Next, the seller will send you the Offer and Acceptance to sign. It becomes binding once both of you have signed it.'
            : 'Next, the seller\'s conveyancer or solicitor prepares the contract. Nothing is binding until the contract is signed (or exchanged), and the cooling-off rules for your state apply.';
    }

    private function record(Offer $offer, string $action, string $role, ?User $by, ?string $reason, ?int $versionId = null): void
    {
        OfferResponse::query()->create(['offer_id' => $offer->id, 'offer_version_id' => $versionId ?? $offer->current_version_id, 'action' => $action, 'role' => $role, 'user_id' => $by?->id, 'reason' => $reason]);
        $label = OfferResponse::ACTIONS[$action] ?? $action;
        $who = match ($role) {
            'buyer' => 'the buyer',
            'vendor' => 'the vendor',
            default => $by->name ?? 'the seller',
        };
        $offer->conversation?->messages()->create(['direction' => 'note', 'channel' => 'note', 'sender_kind' => 'system', 'status' => 'sent',
            'body' => "Offer {$label} by {$who}".($reason !== null && trim($reason) !== '' ? ': '.trim($reason) : '.'), 'meta' => ['offer_id' => $offer->id]]);
    }

    private function tellSeller(Offer $offer, string $what): void
    {
        $conversation = $offer->conversation;
        if ($conversation === null) {
            return;
        }
        $recipients = $this->inbox->recipients($conversation);
        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new OfferReceived($offer, $what));
        }
    }

    private function ensureAwaitingSeller(Offer $offer): void
    {
        if ($offer->status !== 'submitted' || $offer->awaiting !== 'seller') {
            throw ValidationException::withMessages(['offer' => $offer->status === 'countered' ? 'You have countered this offer: wait for the buyer.' : 'This offer is '.mb_strtolower($offer->statusLabel()).'.']);
        }
    }

    private function ensureVisible(Offer $offer): void
    {
        $listing = $offer->listing;
        $sealed = $listing !== null ? self::sealed($listing) : null;
        if ($sealed !== null) {
            throw ValidationException::withMessages(['offer' => 'Offers are sealed until '.$sealed->copy()->setTimezone('Australia/Sydney')->format('j M, g:ia').'.']);
        }
    }

    /** Sellers who require verified ID can only accept offers from verified buyers; the buyer is asked to verify. */
    private function ensureIdentity(Offer $offer): void
    {
        if (! ListingOfferSettings::for($offer->listing_id)->require_id || BuyerIdentity::verified($offer)) {
            return;
        }
        if ($offer->contact !== null) {
            $this->messages->email($offer->contact, new OfferSentToBuyer($offer, 'verify_needed', 'The seller would like to go ahead with your offer once your ID is verified. Verify with your bank from this link; it takes about a minute.'));
        }
        throw ValidationException::withMessages(['offer' => 'This listing needs verified ID before an offer is accepted. We have asked the buyer to verify.']);
    }
}
