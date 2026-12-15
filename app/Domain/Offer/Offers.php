<?php

namespace App\Domain\Offer;

use App\Domain\Contact\Contacts;
use App\Domain\Inbox\Inbox;
use App\Domain\Inspection\BuyerMessages;
use App\Domain\Leads\BuyerScores;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferRound;
use App\Domain\Offer\Models\OfferVersion;
use App\Domain\Offer\Notifications\OfferConfirmRequest;
use App\Domain\Offer\Notifications\OfferSentToBuyer;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Trust\TrustSignals;
use App\Domain\Verification\BuyerIdentity;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Buyers' written offers: made online, entered by the seller or agent from a phone call or email,
 * updated or withdrawn by the buyer. Every set of terms is kept as a version, every change goes to
 * the buyer's conversation and the outbox, and nothing here is a contract.
 *
 * @phpstan-type Terms array{price: int, deposit?: int|null, deposit_percent?: float|null, settlement_days?: int|null, conditions?: list<array{type: string, days?: int|null, lender?: string|null, details?: string|null}>, inclusions?: string|null, exclusions?: string|null, buyer_names?: list<string>, conveyancer?: string|null, message?: string|null, open_until?: Carbon|null}
 */
class Offers
{
    public function __construct(
        private readonly Contacts $contacts,
        private readonly Inbox $inbox,
        private readonly BuyerMessages $messages,
        private readonly Outbox $outbox,
        private readonly AuditLogger $audit,
    ) {}

    /** Why this listing can't take offers right now, or null when it can. */
    public static function closedReason(Listing $listing): ?string
    {
        if ($listing->listing_type === ListingType::Rental) {
            return 'This home is for rent, so it does not take offers.';
        }
        if (! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true)) {
            return 'This home is not taking offers.';
        }
        $settings = ListingOfferSettings::for($listing->id);
        if (! $settings->accepting) {
            return 'The seller is not taking online offers for this home. You can still send an enquiry.';
        }
        if ($listing->sale_method === SaleMethod::Auction && ! $settings->pre_auction) {
            return 'This home is going to auction and the seller is not taking offers before it.';
        }

        return null;
    }

    /** Tenders and expressions of interest with a closing date keep offers sealed until then. */
    public static function sealedUntil(Listing $listing): ?Carbon
    {
        $closes = ListingOfferSettings::for($listing->id)->closes_at;

        return $closes !== null && $closes->isFuture() && in_array($listing->sale_method, [SaleMethod::Tender, SaleMethod::ExpressionsOfInterest], true) ? $closes : null;
    }

    /**
     * A new offer. Online offers come with a verified mobile; offers the seller or agent enters
     * from a call or email are sent to the buyer to confirm.
     *
     * @param  Terms  $terms
     * @param  array{name: string, email?: string|null, phone?: string|null}  $buyer
     */
    public function submit(Listing $listing, array $terms, array $buyer, string $source = 'web', ?User $by = null, bool $mobileVerified = false): Offer
    {
        $reason = self::closedReason($listing);
        if ($reason !== null) {
            throw ValidationException::withMessages(['price' => $reason]);
        }
        $owner = Inbox::ownerFor($listing);
        $contact = $this->contacts->match($owner, $buyer['name'], $buyer['email'] ?? null, $buyer['phone'] ?? null, 'offer');
        // The offer email tells the agent about a web offer; one entered by the team needs no email (AO-04).
        $conversation = $this->inbox->conversationFor($owner, $contact, $listing, 'offer', notifyLead: false);

        $settings = ListingOfferSettings::for($listing->id);
        $held = $source === 'web' && $settings->require_id_to_offer && BuyerIdentity::current($contact) === null;
        $offer = DB::transaction(function () use ($listing, $owner, $contact, $conversation, $terms, $source, $by, $mobileVerified, $held): Offer {
            $offer = Offer::query()->create([
                'token' => Str::random(40), 'listing_id' => $listing->id, 'agency_id' => $owner['agency_id'], 'owner_user_id' => $owner['owner_user_id'],
                'contact_id' => $contact->id, 'conversation_id' => $conversation->id, 'status' => 'submitted', 'awaiting' => 'seller', 'source' => $source,
                'buyer_confirmed_at' => $source === 'web' ? now() : null, 'mobile_verified_at' => $mobileVerified ? now() : null,
                'held_for_id_at' => $held ? now() : null,
            ]);
            $this->addVersion($offer, $terms, 'buyer', $by);
            if (! $held) {
                $this->outbox->record('offer', $offer->id, 'offer.submitted', ['listing_id' => $listing->id, 'source' => $source], $listing->agency_id);
            }

            return $offer;
        });
        app(TrustSignals::class)->offer($offer); // offers on homes far apart (Sprint 17.5)
        app(BuyerScores::class)->rescoreContact($listing->id, $contact->id); // an offer sets the score to 100 (Sprint 47.3)

        if ($held) {
            $this->messages->email($contact, new OfferSentToBuyer($offer, 'verify_needed', 'The seller asks buyers to verify their ID before an offer is sent. Verify with your bank from this link, and your offer goes to the seller straight away.'));
        } elseif ($source === 'web') {
            $this->inbox->receive($conversation, $this->describe($offer, 'Made an offer'), 'web', 'contact', ['source' => 'Offer', 'offer_id' => $offer->id], notify: false);
            $this->tellSeller($offer, 'new');
            $this->messages->email($contact, new OfferSentToBuyer($offer, 'sent'));
        } else {
            $this->note($offer, 'Offer entered by '.($by->name ?? 'the seller').' from a call or message: '.$this->summary($offer));
            $this->messages->email($contact, new OfferConfirmRequest($offer));
            $this->messages->text($contact, $conversation, 'Please confirm the offer you made on '.$listing->displayAddress().': '.self::link($offer), urgent: true);
            $this->audit->log('offer.entered', $offer, [], ['source' => $source], $by);
        }

        return $offer->refresh();
    }

    /**
     * The buyer changes their offer (a higher price, fewer conditions...). The seller answers the new
     * terms; a counter they were answering is replaced.
     *
     * @param  Terms  $terms
     */
    public function update(Offer $offer, array $terms): Offer
    {
        $this->ensureOpen($offer);
        $listing = $offer->listing;
        DB::transaction(function () use ($offer, $terms, $listing): void {
            $this->addVersion($offer, $terms, 'buyer', null);
            $round = $offer->offer_round_id !== null ? OfferRound::query()->find($offer->offer_round_id) : null;
            $offer->forceFill(['status' => 'submitted', 'awaiting' => 'seller', 'deferred_at' => null, 'buyer_confirmed_at' => $offer->buyer_confirmed_at ?? now(),
                'final_confirmed_at' => $round?->isRunning() ? now() : $offer->final_confirmed_at])->save();
            $this->outbox->record('offer', $offer->id, 'offer.updated', ['listing_id' => $offer->listing_id], $listing?->agency_id);
        });
        if ($offer->held_for_id_at !== null) {
            return $offer->refresh(); // still waiting for ID: the seller sees it once verified
        }
        if ($offer->conversation !== null) {
            $this->inbox->receive($offer->conversation, $this->describe($offer->refresh(), 'Updated their offer'), 'web', 'contact', ['source' => 'Offer', 'offer_id' => $offer->id], notify: false);
        }
        $this->tellSeller($offer, 'updated');

        return $offer->refresh();
    }

    /** A buyer verified their ID: an offer held until then goes to the seller now. */
    public function release(Offer $offer): void
    {
        if ($offer->held_for_id_at === null) {
            return;
        }
        $offer->forceFill(['held_for_id_at' => null])->save();
        $this->outbox->record('offer', $offer->id, 'offer.submitted', ['listing_id' => $offer->listing_id, 'source' => $offer->source], $offer->agency_id);
        if ($offer->conversation !== null) {
            $this->inbox->receive($offer->conversation, $this->describe($offer, 'Made an offer (ID verified)'), 'web', 'contact', ['source' => 'Offer', 'offer_id' => $offer->id], notify: false);
        }
        $this->tellSeller($offer, 'new');
        if ($offer->contact !== null) {
            $this->messages->email($offer->contact, new OfferSentToBuyer($offer, 'sent'));
        }
    }

    public function withdraw(Offer $offer): void
    {
        $this->ensureOpen($offer);
        $offer->forceFill(['status' => 'withdrawn', 'awaiting' => 'none', 'decided_at' => now()])->save();
        $this->outbox->record('offer', $offer->id, 'offer.withdrawn', ['listing_id' => $offer->listing_id], $offer->listing?->agency_id);
        if ($offer->held_for_id_at !== null) {
            return;
        }
        if ($offer->conversation !== null) {
            $this->inbox->receive($offer->conversation, 'Withdrew their offer.', 'web', 'contact', ['source' => 'Offer', 'offer_id' => $offer->id], notify: false);
        }
        $this->tellSeller($offer, 'withdrawn');
    }

    /** The buyer confirms an offer the seller or agent entered for them. */
    public function confirm(Offer $offer): void
    {
        if ($offer->buyer_confirmed_at !== null) {
            return;
        }
        $offer->forceFill(['buyer_confirmed_at' => now()])->save();
        $this->note($offer, 'The buyer confirmed this offer.');
        $this->outbox->record('offer', $offer->id, 'offer.confirmed', ['listing_id' => $offer->listing_id], $offer->agency_id);
    }

    /** Daily: offers past their "open until" time expire. */
    public function expireDue(): int
    {
        $count = 0;
        Offer::query()->with(['listing', 'conversation', 'contact'])->whereIn('status', Offer::OPEN)->whereNotNull('open_until')->where('open_until', '<', now())
            ->each(function (Offer $offer) use (&$count): void {
                $offer->forceFill(['status' => 'expired', 'awaiting' => 'none', 'decided_at' => now()])->save();
                $this->outbox->record('offer', $offer->id, 'offer.expired', ['listing_id' => $offer->listing_id], $offer->listing?->agency_id);
                $this->note($offer, 'The offer expired: the time it was open until has passed.');
                $count++;
            });

        return $count;
    }

    /**
     * @param  Terms  $terms
     */
    public function addVersion(Offer $offer, array $terms, string $madeBy, ?User $by): OfferVersion
    {
        $number = (int) OfferVersion::query()->where('offer_id', $offer->id)->max('number') + 1;
        $version = OfferVersion::query()->create([
            'offer_id' => $offer->id, 'number' => $number,
            'price_cents' => $terms['price'] * 100,
            'deposit_cents' => isset($terms['deposit']) ? $terms['deposit'] * 100 : null,
            'deposit_percent' => $terms['deposit_percent'] ?? null,
            'settlement_days' => $terms['settlement_days'] ?? null,
            'conditions' => $terms['conditions'] ?? [],
            'inclusions' => $terms['inclusions'] ?? null, 'exclusions' => $terms['exclusions'] ?? null,
            'buyer_names' => array_values(array_filter($terms['buyer_names'] ?? [])),
            'conveyancer' => $terms['conveyancer'] ?? null, 'message' => $terms['message'] ?? null,
            'open_until' => $terms['open_until'] ?? null,
            'made_by' => $madeBy, 'made_by_user_id' => $by?->id,
        ]);
        $offer->forceFill(['current_version_id' => $version->id, 'open_until' => $version->open_until])->save();

        return $version;
    }

    /** "$1,250,000 · deposit 10% · 30-day settlement · Subject to finance (21 days)" */
    public function summary(Offer $offer): string
    {
        $v = $offer->current;
        if ($v === null) {
            return '';
        }

        return implode(' · ', array_filter([
            $v->priceText(),
            $v->depositText() !== null ? 'deposit '.$v->depositText() : null,
            $v->settlement_days !== null ? $v->settlement_days.'-day settlement' : null,
            $v->conditionsText(),
            $v->open_until !== null ? 'open until '.$v->open_until->copy()->setTimezone('Australia/Sydney')->format('j M, g:ia') : null,
        ]));
    }

    public static function link(Offer $offer): string
    {
        return url('/offers/'.$offer->token);
    }

    /** What goes into the seller's inbox. Sealed offers (tenders, EOI) don't show their terms. */
    private function describe(Offer $offer, string $what): string
    {
        $listing = $offer->listing;
        $sealed = $listing !== null ? self::sealedUntil($listing) : null;
        if ($sealed !== null) {
            return "{$what}. It is sealed until ".$sealed->copy()->setTimezone('Australia/Sydney')->format('j M, g:ia').', when it opens in the offers page.';
        }

        return "{$what}: ".$this->summary($offer).'.';
    }

    private function note(Offer $offer, string $body): void
    {
        $offer->conversation?->messages()->create(['direction' => 'note', 'channel' => 'note', 'sender_kind' => 'system', 'status' => 'sent', 'body' => $body, 'meta' => ['offer_id' => $offer->id]]);
    }

    private function tellSeller(Offer $offer, string $what): void
    {
        app(OfferAlerts::class)->seller($offer, $what);
    }

    private function ensureOpen(Offer $offer): void
    {
        if (! $offer->isOpen()) {
            throw ValidationException::withMessages(['offer' => 'This offer is '.mb_strtolower($offer->statusLabel()).', so it can no longer be changed.']);
        }
    }
}
