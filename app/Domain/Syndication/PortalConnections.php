<?php

namespace App\Domain\Syndication;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The agency's Portals page: which portals are connected and how, which ones new listings go to
 * by default, the feed address, and each connection's health.
 */
class PortalConnections
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function overview(Agency $agency): array
    {
        $accounts = AgencyPortalAccount::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->get()->keyBy('portal_id');
        $house = (int) config('syndication.house_agency_id') === $agency->id;
        $listingIds = DB::table('listings')->where(fn ($q) => $q->where('agency_id', $agency->id)->when($house, fn ($q) => $q->orWhereNull('agency_id')))->pluck('id');
        $counts = DB::table('listing_portal_states')->whereIn('listing_id', $listingIds)
            ->selectRaw('portal_id, status, count(*) as total')->groupBy('portal_id', 'status')->get()
            ->groupBy('portal_id');

        $rows = [];
        foreach (Portal::query()->where('is_active', true)->orderBy('sort_order')->get() as $portal) {
            /** @var AgencyPortalAccount|null $account */
            $account = $accounts->get($portal->id);
            $byStatus = collect($counts->get($portal->id, []))->mapWithKeys(fn ($r) => [(string) $r->status => (int) $r->total]);
            $ftp = (array) ($account?->settings['ftp'] ?? []);
            $rows[] = [
                'key' => $portal->key,
                'name' => $portal->name,
                'website' => $portal->website,
                'group' => $portal->group,
                'group_label' => Portal::GROUPS[$portal->group] ?? $portal->group,
                'ready' => $portal->isReady(),
                'connector' => $portal->connector,
                'states' => $portal->states,
                'connected' => $account !== null && $account->status === 'connected' && ($account->settings['via'] ?? 'own') !== 'soldly',
                'portal_agency_id' => $account?->portal_agency_id,
                'default' => (bool) ($account?->settings['default'] ?? $portal->default_on),
                'delivery' => $account?->settings['delivery'] ?? 'feed',
                'ftp' => ['host' => $ftp['host'] ?? '', 'username' => $ftp['username'] ?? '', 'directory' => $ftp['directory'] ?? '', 'has_password' => ($ftp['password'] ?? '') !== ''],
                'feed_url' => $account?->feed_token !== null ? route('feeds.reaxml', ['token' => $account->feed_token]) : null,
                'last_synced_at' => $account?->last_synced_at?->toIso8601String(),
                'last_error' => $account?->last_error,
                // Sprint 31.1: list through the agency's own account, or through Soldly's.
                'via' => ($account?->settings['via'] ?? 'own') === 'soldly' ? 'soldly' : 'own',
                // Sprint 32.2: requested, approved, declined or suspended by the Soldly team.
                'soldly_state' => $account?->settings['soldly'] ?? (($account?->settings['via'] ?? 'own') === 'soldly' ? 'approved' : null),
                'soldly_note' => $account?->settings['soldly_note'] ?? null,
                'soldly_route' => ! $house && SoldlyRoute::eligible($portal),
                'live' => (int) ($byStatus['live'] ?? 0),
                'needs_fix' => (int) ($byStatus['rejected'] ?? 0),
                'waiting' => (int) ($byStatus['queued'] ?? 0) + (int) ($byStatus['sending'] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * @param  array{portal_agency_id?: string|null, default?: bool, delivery?: string|null, ftp?: array<string, mixed>}  $data
     */
    public function save(Agency $agency, Portal $portal, array $data, User $by): AgencyPortalAccount
    {
        $account = AgencyPortalAccount::query()->withoutGlobalScopes()->firstOrNew(['agency_id' => $agency->id, 'portal_id' => $portal->id]);
        $settings = (array) ($account->settings ?? []);
        if (array_key_exists('default', $data)) {
            $settings['default'] = (bool) $data['default'];
        }
        if (array_key_exists('delivery', $data) && in_array($data['delivery'], ['feed', 'ftp'], true)) {
            $settings['delivery'] = $data['delivery'];
        }
        if (isset($data['ftp'])) {
            $old = (array) ($settings['ftp'] ?? []);
            $new = array_intersect_key($data['ftp'], array_flip(['host', 'username', 'password', 'directory']));
            if (($new['password'] ?? '') === '') {
                $new['password'] = $old['password'] ?? ''; // blank keeps the saved password
            }
            $settings['ftp'] = $new + ['tls' => true];
        }
        $id = array_key_exists('portal_agency_id', $data) ? trim((string) $data['portal_agency_id']) : (string) $account->portal_agency_id;
        $wasConnected = $account->exists && $account->status === 'connected';
        $account->forceFill([
            'portal_agency_id' => $id !== '' ? $id : null,
            'status' => $id !== '' ? 'connected' : 'disconnected',
            'connected_at' => $id !== '' ? ($account->connected_at ?? now()) : null,
            'settings' => $settings,
        ])->save();
        if ($account->status === 'connected' && $account->feed_token === null && ($settings['delivery'] ?? 'feed') === 'feed' && $portal->connector === 'reaxml') {
            $account->rotateFeedToken();
        }
        $this->audit->log('portal.connection_saved', $account, [], ['portal' => $portal->key, 'connected' => $account->status === 'connected'], $by);

        if (! $wasConnected && $account->status === 'connected') {
            $this->resend($agency, $portal); // listings waiting for this connection go now
        }

        return $account;
    }

    /** Queue the agency's listings on this portal again (waiting or needing a fix). */
    public function resend(Agency $agency, Portal $portal): int
    {
        $house = (int) config('syndication.house_agency_id') === $agency->id;
        $listingIds = DB::table('listings')->where(fn ($q) => $q->where('agency_id', $agency->id)->when($house, fn ($q) => $q->orWhereNull('agency_id')))->pluck('id');
        $states = ListingPortalState::query()->where('portal_id', $portal->id)->whereIn('listing_id', $listingIds)
            ->whereIn('status', [PortalListingStatus::Queued->value, PortalListingStatus::Rejected->value])->get();
        foreach ($states as $state) {
            $state->forceFill(['status' => PortalListingStatus::Queued, 'attempts' => 0])->save();
            SendToPortal::dispatch($state->id);
        }

        return $states->count();
    }
}
