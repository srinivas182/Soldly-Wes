<?php

namespace App\Domain\Syndication;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Sre\SreFeed;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Launches\PortalLaunch;
use App\Domain\Syndication\Launches\PortalLaunches;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\Reaxml\PortalChecks;
use App\Support\Brand;

/**
 * Where a listing stands on each portal, for the studio and dashboards: the portals it is
 * selected for (or would go to by default), the live status in plain words, the ad link and
 * anything that needs fixing first.
 */
class PortalStatus
{
    public const LABELS = [
        'not_selected' => 'Not sending',
        'on_hold' => 'Waiting for the licence check',
        'queued' => 'Queued',
        'sending' => 'Sending',
        'draft' => 'Draft: choose a package there', // Sprint 63.1: socialrealestate.ai keeps it as a draft
        'live' => 'Live',
        'rejected' => 'Needs a fix',
        'removed' => 'Removed',
    ];

    /** Sprint 71.12: problems only HQ can clear (partner agency, licence, portal connection). */
    public const HQ_SIDE = ['agency', 'licence', 'not_connected', 'not_ready'];

    public function __construct(private readonly PortalChecks $checks) {}

    /**
     * The portals a new listing goes to unless someone unticks them.
     *
     * @return list<Portal>
     */
    public function defaults(Listing $listing): array
    {
        // The agency's own choices: a main portal it switched off, a directory portal it switched on.
        $agencyId = PortalAccounts::agencyIdFor($listing);
        $choices = $agencyId === null ? collect() : AgencyPortalAccount::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->get()
            ->mapWithKeys(fn (AgencyPortalAccount $a) => [$a->portal_id => $a->settings['default'] ?? null]);

        return array_values(Portal::query()->where('is_active', true)->orderBy('sort_order')->get()
            ->filter(function (Portal $p) use ($listing, $choices): bool {
                $choice = $choices->get($p->id);

                if ($p->connector === 'sre') {
                    // socialrealestate.ai follows the package bought, or the agency's SRE feed switch (Sprint 31.2).
                    return $p->suits($listing) && $choice !== false && $p->default_on && SreFeed::wants($listing);
                }

                return $p->suits($listing) && ($choice === null ? $p->default_on : (bool) $choice);
            })->all());
    }

    /**
     * @return list<array{key: string, name: string, status: string, label: string, ad_url: string|null, last_sent_at: string|null, problems: list<array{key: string, message: string, fix: string|null, blocks: bool}>}>
     */
    public function for(Listing $listing): array
    {
        $states = ListingPortalState::query()->with('portal')->where('listing_id', $listing->id)->get()->keyBy('portal_id');
        $portals = $states->isNotEmpty()
            ? $states->map(fn (ListingPortalState $s) => $s->portal)->filter()->sortBy('sort_order')->values()->all()
            : $this->defaults($listing);
        $draft = in_array($listing->status, [ListingStatus::Draft, ListingStatus::PendingApproval], true);
        // Sprint 31.1: the launch fee is shown before the listing first goes live through Soldly's account.
        $launched = $listing->agency_id === null || PortalLaunch::query()->where('listing_id', $listing->id)->exists();
        $fee = app(PortalLaunches::class)->feeCents();

        $rows = [];
        foreach ($portals as $portal) {
            /** @var Portal $portal */
            $state = $states->get($portal->id);
            $problems = $this->checks->for($listing, $portal);
            if ($state !== null && $state->status === PortalListingStatus::Draft && $state->last_error !== null) {
                $problems[] = ['key' => 'portal_draft', 'message' => "{$portal->name} needs: {$state->last_error}", 'fix' => null, 'blocks' => false];
            }
            if ($state !== null && $state->status === PortalListingStatus::Rejected && $state->last_error !== null) {
                $problems[] = ['key' => 'portal_error', 'message' => "{$portal->name} said: {$state->last_error}", 'fix' => null, 'blocks' => true];
            }
            if (! $launched && $fee > 0 && SoldlyRoute::uses($listing->agency_id, $portal)) {
                $problems[] = ['key' => 'soldly_launch', 'message' => ('Listed through '.Brand::name().'\'s realestate.com.au and Domain accounts: a $').number_format($fee / 100, $fee % 100 === 0 ? 0 : 2).' launch fee goes on your next invoice when it first goes live. If a portal refuses it, there is no charge.', 'fix' => null, 'blocks' => false];
            }
            $status = $state !== null ? $state->status->value : ($draft ? 'queued' : PortalListingStatus::Queued->value);
            $hqSide = false;
            if ($status !== 'not_selected' && $status !== 'removed' && PortalChecks::blocks($problems)) {
                $status = 'rejected';
                // Sprint 71.12 (client feedback): a private seller can't fix our side, so it reads "Being set up", not "Needs a fix".
                $hqSide = $listing->agency_id === null && collect($problems)->where('blocks', true)->every(fn (array $p) => in_array($p['key'], self::HQ_SIDE, true));
                if ($hqSide) {
                    $status = 'on_hold';
                }
            }
            $rows[] = [
                'key' => $portal->key,
                'name' => $portal->name,
                'status' => $status,
                'label' => $draft && $state === null && $status === 'queued' ? 'Goes live after approval' : ($hqSide ? 'Being set up' : self::LABELS[$status]),
                'ad_url' => $state?->ad_url,
                'last_sent_at' => $state?->last_sent_at?->toIso8601String(),
                'problems' => $problems,
            ];
        }

        return $rows;
    }
}
