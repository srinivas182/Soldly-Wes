<?php

namespace App\Domain\Syndication;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\Notifications\PortalListingRefused;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * How sending to every portal is going (Sprint 31.5): live, waiting and refused listings with the
 * portal's reason and a fix link, the last good send, and alerts when a portal refuses a listing or
 * stops answering. A daily check sends anything stuck again.
 */
class PortalHealth
{
    /** Waiting longer than this counts as stuck. */
    public const STUCK_HOURS = 6;

    /**
     * One agency's portals (Soldly's own accounts, for the partner agency).
     *
     * @return array{portals: list<array<string, mixed>>, refused: list<array<string, mixed>>}
     */
    public function forAgency(Agency $agency, string $area = 'agency'): array
    {
        $house = SoldlyRoute::houseAgencyId() === $agency->id;
        $listingIds = Listing::acrossAgencies()->where(fn ($q) => $q->where('agency_id', $agency->id)->when($house, fn ($q) => $q->orWhereNull('agency_id')))->pluck('id');

        return $this->report(array_values(array_map('intval', $listingIds->all())), $area);
    }

    /**
     * Every portal across Soldly, for the team (Sprint 31.5).
     *
     * @return array{portals: list<array<string, mixed>>, refused: list<array<string, mixed>>, soldly: list<array{portal: string, connected: bool, last_error: string|null, last_synced_at: string|null}>}
     */
    public function overview(): array
    {
        $report = $this->report(null, 'admin');
        $house = SoldlyRoute::houseAgencyId();
        $report['soldly'] = $house === null ? [] : array_values(Portal::query()->where('is_active', true)->whereIn('key', SoldlyRoute::PORTALS)->orderBy('sort_order')->get()
            ->map(function (Portal $p) use ($house): array {
                $account = AgencyPortalAccount::query()->withoutGlobalScopes()->where('agency_id', $house)->where('portal_id', $p->id)->first();

                return ['portal' => $p->name, 'connected' => $account?->status === 'connected', 'last_error' => $account?->last_error, 'last_synced_at' => $account?->last_synced_at?->toIso8601String()];
            })->all());

        return $report;
    }

    /**
     * @param  list<int>|null  $listingIds  null for every listing
     * @return array{portals: list<array<string, mixed>>, refused: list<array<string, mixed>>}
     */
    private function report(?array $listingIds, string $area): array
    {
        $states = ListingPortalState::query()->when($listingIds !== null, fn ($q) => $q->whereIn('listing_id', $listingIds));
        $counts = (clone $states)->toBase()->selectRaw('portal_id, status, count(*) as total')->groupBy('portal_id', 'status')->get()->groupBy('portal_id');
        $lastGood = DB::table('portal_deliveries')->whereIn('outcome', ['live', 'sending', 'removed'])
            ->when($listingIds !== null, fn ($q) => $q->whereIn('listing_id', $listingIds))
            ->selectRaw('portal_id, max(created_at) as at')->groupBy('portal_id')->pluck('at', 'portal_id');
        $stuckBefore = now()->subHours(self::STUCK_HOURS);

        $portals = [];
        foreach (Portal::query()->whereIn('id', $counts->keys())->orderBy('sort_order')->get() as $portal) {
            $by = collect($counts->get($portal->id, []))->mapWithKeys(fn ($r) => [(string) $r->status => (int) $r->total]);
            $stuck = (clone $states)->where('portal_id', $portal->id)->where('status', PortalListingStatus::Queued->value)->where('updated_at', '<', $stuckBefore)->count();
            $refused = (int) ($by['rejected'] ?? 0);
            $portals[] = [
                'key' => $portal->key,
                'name' => $portal->name,
                'live' => (int) ($by['live'] ?? 0),
                'waiting' => (int) ($by['queued'] ?? 0) + (int) ($by['sending'] ?? 0) + (int) ($by['on_hold'] ?? 0),
                'refused' => $refused,
                'stuck' => $stuck,
                'last_good_at' => isset($lastGood[$portal->id]) ? Carbon::parse((string) $lastGood[$portal->id])->toIso8601String() : null,
                'health' => $refused > 0 || $stuck > 0 ? 'attention' : 'ok',
            ];
        }

        $refused = array_values((clone $states)->where('status', PortalListingStatus::Rejected->value)->with('portal')->latest('updated_at')->limit(50)->get()
            ->map(function (ListingPortalState $s) use ($area): ?array {
                $listing = Listing::acrossAgencies()->find($s->listing_id);

                return $listing === null ? null : [
                    'listing' => $listing->displayAddress(),
                    'portal' => (string) $s->portal?->name,
                    'reason' => (string) ($s->last_error ?? 'The portal refused it without a reason.'),
                    'fix_url' => self::fixUrl($listing, $area),
                    'at' => $s->updated_at?->toIso8601String(),
                ];
            })->filter()->all());

        return ['portals' => $portals, 'refused' => $refused];
    }

    public static function fixUrl(Listing $listing, string $area = 'agency'): string
    {
        $prefix = match (true) {
            $area === 'admin' => '/admin/listings/',
            $listing->agency_id === null => '/seller/listings/',
            default => '/agency/listings/',
        };

        return url($prefix.$listing->public_id.'/edit');
    }

    /** A portal refused a listing: tell the people who can fix it, once a day per listing and portal. */
    public function refused(ListingPortalState $state): void
    {
        $listing = Listing::acrossAgencies()->find($state->listing_id);
        $portal = $state->portal;
        if ($listing === null || $portal === null || ! Cache::add("portal-refused:{$state->id}", true, now()->addDay())) {
            return;
        }
        $reason = (string) ($state->last_error ?? 'No reason was given.');
        $notice = new PortalListingRefused($listing, $portal->name, $reason, self::fixUrl($listing));
        if ($listing->agency_id !== null) {
            $agency = Agency::query()->find($listing->agency_id);
            $people = $agency?->principals() ?? collect();
            if ($listing->leadAgent !== null && ! $people->contains('id', $listing->leadAgent->id)) {
                $people->push($listing->leadAgent);
            }
            Notification::send($people, $notice);
        } elseif ($listing->seller_id !== null && $listing->seller !== null) {
            $listing->seller->notify($notice);
        }
        // Through Soldly's own accounts the Soldly team hears too.
        if (($listing->agency_id === null || $state->via === 'soldly') && ($support = config('soldly.support_email')) !== null && $support !== '') {
            Notification::route('mail', (string) $support)->notify(new PortalListingRefused($listing, $portal->name, $reason, url('/admin/portal-health')));
        }
    }

    /** Daily: anything waiting too long, or sent with no answer for a day, is sent again. */
    public function resendStuck(): int
    {
        $count = 0;
        ListingPortalState::query()
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('status', PortalListingStatus::Queued->value)->where('updated_at', '<', now()->subHours(self::STUCK_HOURS)))
                ->orWhere(fn ($w) => $w->where('status', PortalListingStatus::Sending->value)->where('updated_at', '<', now()->subDay())))
            ->where('attempts', '<', 20)
            ->orderBy('id')->each(function (ListingPortalState $state) use (&$count): void {
                $state->forceFill(['status' => PortalListingStatus::Queued])->save();
                SendToPortal::dispatch($state->id);
                $count++;
            });

        return $count;
    }
}
