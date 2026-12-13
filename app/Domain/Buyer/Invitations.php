<?php

namespace App\Domain\Buyer;

use App\Domain\Buyer\Matching\DemandCounter;
use App\Domain\Buyer\Matching\ListingMatcher;
use App\Domain\Buyer\Models\BuyerInvitation;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Buyer\Notifications\HomeForYou;
use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Offer\OfferPlans;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Syndication\ListingLoopPreviews;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Putting a home in front of the buyers it suits. Plus and Assisted sellers, and Pro and Network
 * agencies, can send their listing to matched buyers who turned on "let sellers and agents send me
 * matching homes": an invitation once it is live, or a pre-market preview before it goes live
 * (after the Sprint 8 legal checks, and never to the portals).
 *
 * Only buyers scoring 70 or more; each buyer gets at most three a week from everyone; previews go
 * to at most 30 buyers per listing per week; each buyer hears about a home once per kind. SoldSolo
 * sends them; the sender sees counts, and a buyer's details only if the buyer replies.
 */
class Invitations
{
    public const PREVIEW_STATUSES = [ListingStatus::Draft, ListingStatus::PendingApproval];

    public function __construct(
        private readonly ListingMatcher $matcher,
        private readonly OfferPlans $plans,
        private readonly ComplianceChecklist $compliance,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Whether this listing can send, and why not.
     *
     * @return array{allowed: bool, reason: string|null}
     */
    public function check(Listing $listing, string $kind): array
    {
        if (! $this->plans->hasRoom($listing)) {
            return ['allowed' => false, 'reason' => $listing->agency_id !== null
                ? 'Sending homes to matched buyers comes with the Pro and Network plans.'
                : 'Sending your home to matched buyers comes with the Plus and Assisted packages.'];
        }
        if ($kind === 'invite' && $listing->status !== ListingStatus::Active) {
            return ['allowed' => false, 'reason' => 'Invite buyers once the home is live. Before then, send a preview.'];
        }
        if ($kind === 'preview') {
            if (! in_array($listing->status, self::PREVIEW_STATUSES, true)) {
                return ['allowed' => false, 'reason' => 'Previews are for homes that are not live yet.'];
            }
            if ($this->compliance->blocking($listing, 'live') !== []) {
                return ['allowed' => false, 'reason' => 'Finish the legal checklist first: a preview is still offering the home for sale.'];
            }
        }

        return ['allowed' => true, 'reason' => null];
    }

    /**
     * The buyers who would receive it now: best search per buyer, strongest first.
     *
     * @return list<array{user_id: int, search: BuyerSearch, score: int, reasons: list<string>}>
     */
    public function audience(Listing $listing, string $kind): array
    {
        $probe = $listing;
        if ($kind === 'preview') {
            $probe = $listing->replicate();
            $probe->status = ListingStatus::Active;
        }

        $already = BuyerInvitation::query()->where('listing_id', $listing->id)->where('kind', $kind)->pluck('user_id')->all();
        $busy = BuyerInvitation::query()->where('sent_at', '>', now()->subWeek())->groupBy('user_id')
            ->havingRaw('count(*) >= ?', [(int) config('buyers.invitations.buyer_weekly_cap', 3)])->pluck('user_id')->all();
        $open = DB::table('buyer_profiles')->where('open_to_contact', true)->whereNull('emails_stopped_at')->pluck('user_id')->all();

        $best = [];
        foreach ($this->matcher->fresh()->matchAll($probe, $this->matcher->candidates($probe), false) as ['search' => $search, 'match' => $match]) {
            $user = $search->user_id;
            if ($match->score < (int) config('buyers.invitations.min_score', 70) || ! in_array($user, $open, true) || in_array($user, $already, true) || in_array($user, $busy, true)
                || $user === $listing->seller_id || isset($best[$user])) {
                continue;
            }
            $best[$user] = ['user_id' => $user, 'search' => $search, 'score' => $match->score, 'reasons' => $match->reasons];
        }
        $audience = array_values($best);

        if ($kind === 'preview') {
            $sent = BuyerInvitation::query()->where('listing_id', $listing->id)->where('kind', 'preview')->where('sent_at', '>', now()->subWeek())->count();
            $audience = array_slice($audience, 0, max(0, (int) config('buyers.invitations.preview_weekly_cap', 30) - $sent));
        }

        return $audience;
    }

    /**
     * Sends to the current audience. Returns how many buyers it went to.
     */
    public function send(Listing $listing, string $kind, User $sender): int
    {
        $check = $this->check($listing, $kind);
        if (! $check['allowed']) {
            throw ValidationException::withMessages(['invitations' => (string) $check['reason']]);
        }
        $sent = 0;
        foreach ($this->audience($listing, $kind) as $target) {
            $invitation = BuyerInvitation::query()->create([
                'listing_id' => $listing->id,
                'user_id' => $target['user_id'],
                'buyer_search_id' => $target['search']->id,
                'sender_user_id' => $sender->id,
                'agency_id' => $listing->agency_id,
                'kind' => $kind,
                'score' => $target['score'],
                'reasons' => $target['reasons'],
                'token' => Str::random(32),
                'sent_at' => now(),
            ]);
            $target['search']->user->notify(new HomeForYou($invitation));
            $sent++;
        }
        $this->audit->log('buyer_invitations.sent', $listing, [], ['kind' => $kind, 'buyers' => $sent], $sender);
        if ($kind === 'preview') {
            app(ListingLoopPreviews::class)->queue($listing); // also on Listing Loop, if connected (Sprint 13.5)
        }

        return $sent;
    }

    /**
     * Everything a seller or agency sees about demand for one listing: the demand counts and, for
     * sending, whether they can, why not, and how many buyers it would reach. Never who.
     *
     * @return array<string, mixed>
     */
    public function panel(Listing $listing): array
    {
        $kind = $listing->status === ListingStatus::Active ? 'invite' : (in_array($listing->status, self::PREVIEW_STATUSES, true) ? 'preview' : null);
        $check = $kind !== null ? $this->check($listing, $kind) : ['allowed' => false, 'reason' => null];

        return [
            'demand' => app(DemandCounter::class)->listingDisplay($listing),
            'send' => $kind === null ? null : [
                'kind' => $kind,
                'allowed' => $check['allowed'],
                'reason' => $check['reason'],
                'audience' => $check['allowed'] ? count($this->audience($listing, $kind)) : null,
                'stats' => $this->stats($listing, $kind),
            ],
        ];
    }

    /**
     * What the sender sees: counts only.
     *
     * @return array{sent: int, opened: int, replied: int}
     */
    public function stats(Listing $listing, string $kind): array
    {
        $rows = BuyerInvitation::query()->where('listing_id', $listing->id)->where('kind', $kind)->get(['status', 'opened_at']);

        return [
            'sent' => $rows->count(),
            'opened' => $rows->whereNotNull('opened_at')->count(),
            'replied' => $rows->where('status', 'replied')->count(),
        ];
    }

    public function opened(BuyerInvitation $invitation): void
    {
        if ($invitation->opened_at === null) {
            $invitation->forceFill(['opened_at' => now(), 'status' => $invitation->status === 'sent' ? 'opened' : $invitation->status])->save();
        }
    }

    /**
     * The buyer replies: now, and only now, the seller learns who they are (an enquiry in the
     * inbox, with the buyer's name and email).
     */
    public function reply(BuyerInvitation $invitation, ?string $message, ?string $phone): void
    {
        /** @var Listing $listing */
        $listing = $invitation->listing;
        $user = $invitation->user;
        $intro = $invitation->kind === 'preview' ? 'Interested in your home before it goes live ('.Brand::name().' preview).' : 'Interested in your home (sent by '.Brand::name().' to a matched buyer).';
        $enquiry = app(ListingEnquiries::class)->receive($listing, [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $phone,
            'message' => trim($intro.($message !== null && trim($message) !== '' ? "\n\n".trim($message) : '')),
        ], EnquirySource::SoldSolo);
        $invitation->forceFill(['status' => 'replied', 'replied_at' => now(), 'opened_at' => $invitation->opened_at ?? now(), 'enquiry_id' => $enquiry->id])->save();
        $this->audit->log('buyer_invitations.replied', $listing, [], ['invitation' => $invitation->id], $user);
    }

    public function decline(BuyerInvitation $invitation): void
    {
        if ($invitation->status !== 'replied') {
            $invitation->forceFill(['status' => 'declined', 'opened_at' => $invitation->opened_at ?? now()])->save();
        }
    }
}
