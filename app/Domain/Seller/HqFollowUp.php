<?php

namespace App\Domain\Seller;

use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Models\Listing;
use App\Domain\Seller\Notifications\BuyersWaiting;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sprint 69.7: buyers waiting on private sellers, the automatic reminder, and portal ads that need HQ.
 * The seller is reminded once at 24 hours; at 48 hours HQ is asked to call.
 */
class HqFollowUp
{
    public const REMIND_AFTER_HOURS = HqPrivateSelling::UNANSWERED_HOURS;

    public const CALL_AFTER_HOURS = 48;

    /** Reminders only for enquiries from the last week, so an old backlog never floods a seller. */
    private const LOOK_BACK_DAYS = 7;

    /** @return Builder<Enquiry> buyer enquiries on HQ listings with no reply yet, older than a day */
    public function waiting(): Builder
    {
        return Enquiry::query()
            ->whereIn('listing_id', Listing::acrossAgencies()->whereNull('agency_id')->select('id'))
            ->where('status', EnquiryStatus::New)
            ->whereNull('first_replied_at')
            ->where('received_at', '<=', now()->subHours(self::REMIND_AFTER_HOURS));
    }

    /** @return array<string, mixed> one page, as the paginator's array */
    public function list(string $show = ''): array
    {
        $now = now();

        return $this->waiting()
            ->when($show === 'call', fn ($q) => $q->where('received_at', '<=', $now->copy()->subHours(self::CALL_AFTER_HOURS)))
            ->oldest('received_at')
            ->paginate(25)->withQueryString()
            ->through(function (Enquiry $e) use ($now): array {
                $listing = Listing::acrossAgencies()->with('seller:id,name,email,phone')->find($e->listing_id);
                $seller = $listing?->seller;

                return [
                    'id' => $e->id,
                    'buyer' => $e->name ?? 'A buyer',
                    'message' => $e->message,
                    'received' => $e->received_at->toIso8601String(),
                    'hours' => (int) $e->received_at->diffInHours($now),
                    'call' => $e->received_at->lte($now->copy()->subHours(self::CALL_AFTER_HOURS)),
                    'reminded' => $e->seller_reminded_at?->toIso8601String(),
                    'listing' => $listing === null ? null : ['public_id' => $listing->public_id, 'address' => $listing->displayAddress()],
                    'seller' => $seller === null ? null : ['id' => $seller->id, 'name' => $seller->name, 'email' => $seller->email, 'phone' => $seller->getAttribute('phone')],
                ];
            })->toArray();
    }

    /** @return array{waiting: int, call: int} */
    public function counts(): array
    {
        return [
            'waiting' => $this->waiting()->count(),
            'call' => $this->waiting()->where('received_at', '<=', now()->subHours(self::CALL_AFTER_HOURS))->count(),
        ];
    }

    /**
     * Tell each seller, in one email, about the buyers who have waited a day; mark each enquiry so it is never
     * mentioned again. Returns how many sellers were emailed.
     */
    public function remindSellers(?Carbon $now = null): int
    {
        $now ??= now();
        $due = $this->waiting()->whereNull('seller_reminded_at')->where('received_at', '>=', $now->copy()->subDays(self::LOOK_BACK_DAYS))->get();

        return $this->send($due, $now);
    }

    /** HQ's "Remind the seller now" for one enquiry. False when the listing has no seller to tell. */
    public function remindNow(Enquiry $enquiry): bool
    {
        return $this->send(collect([$enquiry]), now()) > 0;
    }

    /** @return array<string, mixed> portal ads for HQ listings that were rejected, newest first */
    public function portalFailures(): array
    {
        return ListingPortalState::query()
            ->where('status', PortalListingStatus::Rejected)
            ->whereIn('listing_id', Listing::acrossAgencies()->whereNull('agency_id')->select('id'))
            ->with('portal:id,name')
            ->latest('updated_at')
            ->paginate(25)->withQueryString()
            ->through(function (ListingPortalState $s): array {
                $listing = Listing::acrossAgencies()->with('seller:id,name')->find($s->listing_id);

                return [
                    'id' => $s->id,
                    'portal' => $s->portal->name ?? 'A portal',
                    'error' => $s->last_error,
                    'problems' => collect($s->problems ?? [])->map(fn (array $p) => ['message' => $p['message'], 'fix' => $p['fix']])->values()->all(),
                    'attempts' => $s->attempts,
                    'sent' => $s->last_sent_at?->toIso8601String(),
                    'listing' => $listing === null ? null : ['public_id' => $listing->public_id, 'address' => $listing->displayAddress()],
                    'seller' => $listing?->seller === null ? null : ['id' => $listing->seller->id, 'name' => $listing->seller->name],
                ];
            })->toArray();
    }

    /** @param Collection<int, Enquiry> $enquiries */
    private function send(Collection $enquiries, Carbon $now): int
    {
        $sent = 0;
        $listings = Listing::acrossAgencies()->whereIn('id', $enquiries->pluck('listing_id')->filter()->unique())->get()->keyBy('id');

        foreach ($enquiries->groupBy(fn (Enquiry $e): int => (int) $listings->get($e->listing_id)?->seller_id) as $sellerId => $group) {
            $seller = $sellerId === 0 ? null : User::query()->find($sellerId);
            if ($seller === null) {
                continue;
            }
            $seller->notify(new BuyersWaiting($group->map(fn (Enquiry $e) => [
                'name' => $e->name ?? 'A buyer',
                'address' => $listings->get($e->listing_id)?->displayAddress() ?? 'your home',
            ])->values()->all()));
            Enquiry::query()->whereIn('id', $group->pluck('id'))->update(['seller_reminded_at' => $now]);
            $sent++;
        }

        return $sent;
    }
}
