<?php

namespace App\Domain\Buyer;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Ai\WordingChecks;
use App\Domain\Buyer\Models\BriefReply;
use App\Domain\Buyer\Models\BuyerBrief;
use App\Domain\Buyer\Notifications\BriefReplyAccepted;
use App\Domain\Buyer\Notifications\BriefReplyReceived;
use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\NearbySuburbs;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Domain\Valuation\PropertyType;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Buyer-wanted briefs (Sprint 9.5). Buyers with a confirmed mobile, or licensed buyer's agents
 * once SoldSolo has checked the licence, say what they want. Sellers with a listing or estimate in
 * those suburbs, and Pro and Network agencies, see anonymous cards and reply with a home through
 * SoldSolo. Briefs last 90 days unless renewed.
 *
 * Moderation: contact details are refused in notes and replies; one reply per sender per brief;
 * 20 replies a week per sender, cut to 3 for senders whose replies keep being declined or reported;
 * briefs reported by three senders are hidden until the SoldSolo team looks.
 */
class Briefs
{
    public const DAYS = 90;

    public const WEEKLY_REPLIES = 20;

    public const SLOWED_REPLIES = 3;

    public const HIDE_AFTER_REPORTS = 3;

    public function __construct(
        private readonly BuyerProfiles $profiles,
        private readonly NearbySuburbs $nearby,
        private readonly ComplianceChecklist $compliance,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        $features = array_keys(array_merge(...array_values((array) config('listing.features'))));

        return [
            'suburb_ids' => ['required', 'array', 'min:1', 'max:6'],
            'suburb_ids.*' => ['integer', 'distinct', Rule::exists('suburbs', 'id')],
            'property_types' => ['array', 'max:4'],
            'property_types.*' => [Rule::enum(PropertyType::class)],
            'min_bedrooms' => ['nullable', 'integer', 'min:0', 'max:10'],
            'max_price' => ['required', 'integer', 'min:50000', 'max:100000000'],
            'features' => ['array', 'max:6'],
            'features.*' => ['string', Rule::in($features)],
            'finance' => ['required', Rule::in(array_keys(BuyerBrief::FINANCE))],
            'timing' => ['required', Rule::in(array_keys(BuyerBrief::TIMING))],
            'note' => ['nullable', 'string', 'max:500'],
            'posted_as' => ['required', Rule::in(['buyer', 'agent'])],
            'agent_licence' => ['required_if:posted_as,agent', 'nullable', 'string', 'max:40'],
            'agent_licence_state' => ['required_if:posted_as,agent', 'nullable', Rule::in(['NSW', 'VIC', 'QLD', 'SA', 'WA', 'TAS', 'ACT', 'NT'])],
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated by rules()
     */
    public function save(User $user, array $data, ?BuyerBrief $brief = null): BuyerBrief
    {
        $asAgent = ($data['posted_as'] ?? 'buyer') === 'agent';
        if (! $asAgent && $this->profiles->for($user)->verifiedMobile() === null) {
            throw ValidationException::withMessages(['posted_as' => 'Confirm your mobile under Ready to buy first. It keeps briefs real.']);
        }
        $this->clean($data['note'] ?? null, 'note');
        $badge = $this->profiles->badges($user)['finance'];
        if ($data['finance'] === 'preapproved' && $badge === null && ! $asAgent) {
            throw ValidationException::withMessages(['finance' => 'Add your pre-approval with an offer (or under Ready to buy) to show "pre-approved".']);
        }

        return DB::transaction(function () use ($user, $data, $brief, $asAgent): BuyerBrief {
            $licenceChanged = $brief === null || $brief->agent_licence !== ($data['agent_licence'] ?? null) || $brief->agent_licence_state !== ($data['agent_licence_state'] ?? null);
            $attributes = [
                'posted_as' => $asAgent ? 'agent' : 'buyer',
                'agent_licence' => $asAgent ? trim((string) $data['agent_licence']) : null,
                'agent_licence_state' => $asAgent ? (string) $data['agent_licence_state'] : null,
                'property_types' => array_values(array_unique((array) ($data['property_types'] ?? []))),
                'min_bedrooms' => ($data['min_bedrooms'] ?? null) ?: null,
                'max_price' => (int) $data['max_price'],
                'features' => array_values(array_unique((array) ($data['features'] ?? []))),
                'finance' => (string) $data['finance'],
                'timing' => (string) $data['timing'],
                'note' => isset($data['note']) && trim((string) $data['note']) !== '' ? trim((string) $data['note']) : null,
            ];
            if ($asAgent && $licenceChanged) {
                $attributes['licence_verified_at'] = null;
                $attributes['licence_verified_by'] = null;
            }
            if ($brief === null) {
                $brief = BuyerBrief::query()->create($attributes + ['user_id' => $user->id, 'status' => 'live', 'expires_at' => now()->addDays(self::DAYS)]);
            } else {
                $brief->fill($attributes)->save();
            }
            $brief->suburbs()->sync((array) $data['suburb_ids']);

            return $brief;
        });
    }

    public function renew(BuyerBrief $brief): void
    {
        abort_if($brief->status === 'removed', 403);
        $brief->forceFill(['status' => 'live', 'expires_at' => now()->addDays(self::DAYS)])->save();
    }

    /**
     * Suburbs where this person can see briefs: around their listings and estimates (sellers) or
     * their agency's listings.
     *
     * @return list<int>
     */
    public function area(User $user, ?int $agencyId = null): array
    {
        $home = $agencyId !== null
            ? Listing::acrossAgencies()->where('agency_id', $agencyId)->whereNotNull('suburb_id')->distinct()->pluck('suburb_id')->all()
            : array_merge(
                Listing::acrossAgencies()->where('seller_id', $user->id)->whereNotNull('suburb_id')->distinct()->pluck('suburb_id')->all(),
                PriceEstimate::query()->where('user_id', $user->id)->whereNotNull('suburb_id')->distinct()->pluck('suburb_id')->all(),
            );
        $ids = [];
        foreach (Suburb::query()->whereIn('id', array_unique($home))->get() as $suburb) {
            array_push($ids, ...$this->nearby->ids($suburb, (float) config('buyers.nearby_km', 5)));
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Briefs a seller or agency can see, newest first.
     *
     * @param  list<int>  $suburbIds
     * @return Collection<int, BuyerBrief>
     */
    public function visibleIn(array $suburbIds, int $exceptUserId): Collection
    {
        if ($suburbIds === []) {
            return new Collection;
        }

        return BuyerBrief::query()->visible()->where('user_id', '!=', $exceptUserId)
            ->whereHas('suburbs', fn ($q) => $q->whereIn('suburbs.id', $suburbIds))
            ->with('suburbs')->latest('id')->limit(50)->get();
    }

    /** Pro and Network agencies can reply; Starter agencies see the briefs only. */
    public function agencyCanReply(int $agencyId): bool
    {
        $subscription = AgencySubscription::query()->with('plan')->where('agency_id', $agencyId)->first();

        return $subscription !== null
            && in_array($subscription->status, [SubscriptionStatus::Trialing, SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)
            && in_array($subscription->plan->slug, (array) config('offers.room.agency_plans'), true);
    }

    /** How many more replies this sender can send this week. */
    public function repliesLeft(User $sender): int
    {
        $recent = BriefReply::query()->where('sender_user_id', $sender->id)->latest('id')->limit(10)->pluck('status');
        $cap = $recent->filter(fn ($s) => in_array($s, ['declined', 'reported', 'removed'], true))->count() >= 3 ? self::SLOWED_REPLIES : self::WEEKLY_REPLIES;
        $used = BriefReply::query()->where('sender_user_id', $sender->id)->where('created_at', '>', now()->subWeek())->count();

        return max(0, $cap - $used);
    }

    /**
     * A seller or agency replies with a home.
     *
     * @param  array{kind: string, listing?: string|null, text?: string|null}  $data
     */
    public function reply(BuyerBrief $brief, User $sender, array $data, ?int $agencyId = null): BriefReply
    {
        $area = $this->area($sender, $agencyId);
        $inArea = $brief->suburbs()->whereIn('suburbs.id', $area)->exists();
        if (! $brief->newQuery()->visible()->whereKey($brief->id)->exists() || ! $inArea || $brief->user_id === $sender->id) {
            throw ValidationException::withMessages(['brief' => 'You can only answer live briefs in your area.']);
        }
        if ($agencyId !== null && ! $this->agencyCanReply($agencyId)) {
            throw ValidationException::withMessages(['brief' => 'Answering briefs comes with the Pro and Network plans.']);
        }
        if (BriefReply::query()->where('buyer_brief_id', $brief->id)->where('sender_user_id', $sender->id)->exists()) {
            throw ValidationException::withMessages(['brief' => 'You have already answered this brief.']);
        }
        if ($this->repliesLeft($sender) === 0) {
            throw ValidationException::withMessages(['brief' => 'You have reached your replies for this week. Try again in a few days.']);
        }
        $text = isset($data['text']) && trim((string) $data['text']) !== '' ? trim((string) $data['text']) : null;
        $this->clean($text, 'text');

        $listing = null;
        if ($data['kind'] !== 'offmarket') {
            $listing = Listing::acrossAgencies()->where('public_id', (string) ($data['listing'] ?? ''))
                ->when($agencyId !== null, fn ($q) => $q->where('agency_id', $agencyId), fn ($q) => $q->where('seller_id', $sender->id))
                ->where('listing_type', ListingType::Sale->value)->first();
            $ok = $listing !== null && match ($data['kind']) {
                'listing' => $listing->status === ListingStatus::Active,
                'preview' => in_array($listing->status, [ListingStatus::Draft, ListingStatus::PendingApproval], true) && $this->compliance->blocking($listing, 'live') === [],
                default => false,
            };
            if (! $ok) {
                throw ValidationException::withMessages(['listing' => $data['kind'] === 'preview'
                    ? 'Choose one of your homes that is not live yet and has its legal checklist done.'
                    : 'Choose one of your live homes.']);
            }
        } elseif ($text === null) {
            throw ValidationException::withMessages(['text' => 'Describe the home in a few words.']);
        }

        $reply = BriefReply::query()->create([
            'buyer_brief_id' => $brief->id,
            'sender_user_id' => $sender->id,
            'agency_id' => $agencyId,
            'listing_id' => $listing?->id,
            'kind' => $data['kind'],
            'text' => $text,
        ]);
        $brief->user->notify(new BriefReplyReceived($reply));
        $this->audit->log('buyer_briefs.replied', $brief, [], ['reply' => $reply->id, 'kind' => $reply->kind], $sender);

        return $reply;
    }

    /**
     * The buyer is interested: now the sender gets their name and email (an inbox enquiry for a
     * listing or preview; an email for an off-market home).
     */
    public function accept(BriefReply $reply, ?string $phone): void
    {
        if ($reply->status === 'accepted') {
            return;
        }
        $buyer = $reply->brief->user;
        $enquiryId = null;
        if ($reply->listing !== null) {
            $enquiryId = app(ListingEnquiries::class)->receive($reply->listing, [
                'name' => $buyer->name,
                'email' => $buyer->email,
                'phone' => $phone,
                'message' => 'Interested, in answer to your reply to my buyer brief on '.Brand::name().': '.$reply->brief->summary(),
            ], EnquirySource::SoldSolo)->id;
        } else {
            $reply->sender->notify(new BriefReplyAccepted($reply, $phone));
        }
        $reply->forceFill(['status' => 'accepted', 'answered_at' => now(), 'seen_at' => $reply->seen_at ?? now(), 'enquiry_id' => $enquiryId])->save();
        $this->audit->log('buyer_briefs.accepted', $reply->brief, [], ['reply' => $reply->id], $buyer);
    }

    public function decline(BriefReply $reply): void
    {
        if (in_array($reply->status, ['sent', 'seen'], true)) {
            $reply->forceFill(['status' => 'declined', 'answered_at' => now(), 'seen_at' => $reply->seen_at ?? now()])->save();
        }
    }

    public function reportReply(BriefReply $reply, string $reason): void
    {
        $reply->forceFill(['status' => 'reported', 'report_reason' => mb_substr($reason, 0, 300), 'answered_at' => now()])->save();
        $this->audit->log('buyer_briefs.reply_reported', $reply->brief, [], ['reply' => $reply->id, 'reason' => $reason], $reply->brief->user);
    }

    /** A seller or agency reports a brief; three reports hide it until the SoldSolo team looks. */
    public function reportBrief(BuyerBrief $brief, User $by, string $reason): void
    {
        $brief->increment('reports');
        if ($brief->reports >= self::HIDE_AFTER_REPORTS && $brief->status === 'live') {
            $brief->forceFill(['status' => 'removed'])->save();
        }
        $this->audit->log('buyer_briefs.reported', $brief, [], ['reason' => mb_substr($reason, 0, 300)], $by);
    }

    /**
     * Daily: briefs past 90 days expire; expired briefs are deleted six months later.
     *
     * @return array{expired: int, deleted: int}
     */
    public function expire(): array
    {
        $expired = BuyerBrief::query()->whereIn('status', ['live', 'paused'])->where('expires_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);
        $deleted = BuyerBrief::query()->where('status', 'expired')->where('expires_at', '<', now()->subMonths(6))->delete();

        return ['expired' => $expired, 'deleted' => (int) $deleted];
    }

    private function clean(?string $text, string $field): void
    {
        if ($text !== null && WordingChecks::contactDetails($text) !== []) {
            throw ValidationException::withMessages([$field => 'Remove phone numbers, emails and links. Everyone talks through '.Brand::name().' until the buyer chooses to share their details.']);
        }
    }
}
