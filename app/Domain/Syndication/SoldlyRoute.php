<?php

namespace App\Domain\Syndication;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\Notifications\SoldlyLinkDecided;
use App\Domain\Syndication\Notifications\SoldlyLinkRequested;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Listing on realestate.com.au and Domain through Soldly's accounts (Sprint 31.1). An agency
 * without its own portal subscriptions lists under Soldly's account: the ad carries Soldly's
 * branding with the agent's details, and a launch fee is charged once per listing.
 */
class SoldlyRoute
{
    /** Portals an agency can reach through Soldly's account. */
    public const PORTALS = ['rea', 'domain'];

    public function __construct(private readonly AuditLogger $audit) {}

    public static function eligible(Portal $portal): bool
    {
        return in_array($portal->key, self::PORTALS, true);
    }

    public static function houseAgencyId(): ?int
    {
        $id = config('syndication.house_agency_id');

        return $id !== null && $id !== '' ? (int) $id : null;
    }

    /** Whether the agency lists on this portal through Soldly's account. */
    public static function uses(?int $agencyId, Portal $portal): bool
    {
        if ($agencyId === null || ! self::eligible($portal) || $agencyId === self::houseAgencyId()) {
            return false;
        }
        $settings = AgencyPortalAccount::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->where('portal_id', $portal->id)->value('settings');
        $settings = is_string($settings) ? (array) json_decode($settings, true) : (array) $settings;

        return ($settings['via'] ?? 'own') === 'soldly' && ($settings['soldly'] ?? self::APPROVED) === self::APPROVED;
    }

    /**
     * Agencies listing on this portal through Soldly's account.
     *
     * @return list<int>
     */
    public static function agencyIds(Portal $portal): array
    {
        if (! self::eligible($portal)) {
            return [];
        }

        $house = self::houseAgencyId();
        // settings is a text column, so the choice is read here rather than in SQL.
        $ids = AgencyPortalAccount::query()->withoutGlobalScopes()->where('portal_id', $portal->id)->get()
            ->filter(fn (AgencyPortalAccount $a) => ($a->settings['via'] ?? 'own') === 'soldly')->pluck('agency_id')->all();

        return array_values(array_filter(array_map('intval', $ids), fn (int $id) => $id !== $house && self::uses($id, $portal)));
    }

    /** Approval states for listing through Soldly's account (Sprint 32.2). */
    public const REQUESTED = 'requested';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public const SUSPENDED = 'suspended';

    /**
     * The agency's choice. Through Soldly needs the Soldly team's approval (Sprint 32.2): until it is
     * approved the choice is a request, and listings keep going through the agency's own account.
     * Once approved, the agency can switch back and forth without asking again.
     *
     * @throws ValidationException
     */
    public function set(Agency $agency, Portal $portal, bool $soldly, User $by): AgencyPortalAccount
    {
        $this->assertAvailable($agency, $portal, $soldly);
        if (! $soldly) {
            return $this->move($agency, $portal, false, $by);
        }
        $account = AgencyPortalAccount::query()->withoutGlobalScopes()->firstOrNew(['agency_id' => $agency->id, 'portal_id' => $portal->id]);
        $settings = (array) ($account->settings ?? []);
        $state = $settings['soldly'] ?? null;
        if ($state === self::APPROVED) {
            return $this->move($agency, $portal, true, $by);
        }
        if ($state === self::SUSPENDED) {
            throw ValidationException::withMessages(['via' => "Listing on {$portal->name} through ".Brand::name().' is paused for your agency. Please contact us.']);
        }
        if ($state === self::REQUESTED) {
            return $account;
        }
        $settings['soldly'] = self::REQUESTED;
        $settings['soldly_note'] = null;
        $settings['soldly_requested_at'] = now()->toIso8601String();
        $account->forceFill(['settings' => $settings, 'status' => $account->exists ? $account->status : 'disconnected'])->save();
        $this->audit->log('portal.soldly_requested', $account, [], ['portal' => $portal->key], $by);
        $support = (string) config('soldly.support_email', '');
        if ($support !== '') {
            Notification::route('mail', $support)->notify(new SoldlyLinkRequested($agency->name, $portal->name));
        }

        return $account;
    }

    /**
     * The Soldly team approves an agency's request, and its listings move to Soldly's account.
     *
     * @param  array<int|string, string|null>  $agentIds  user id => the portal's agent ID under Soldly's account
     *
     * @throws ValidationException
     */
    public function approve(Agency $agency, Portal $portal, User $by, array $agentIds = []): AgencyPortalAccount
    {
        $this->assertAvailable($agency, $portal, true);
        if (! $agency->isLicenceVerified()) {
            throw ValidationException::withMessages(['agency' => "Check {$agency->name}'s licence before approving."]);
        }
        $account = AgencyPortalAccount::query()->withoutGlobalScopes()->firstOrNew(['agency_id' => $agency->id, 'portal_id' => $portal->id]);
        $settings = (array) ($account->settings ?? []);
        $settings['soldly'] = self::APPROVED;
        $settings['soldly_note'] = null;
        $settings['agent_ids'] = $this->cleanIds($agentIds + (array) ($settings['agent_ids'] ?? []));
        $account->forceFill(['settings' => $settings, 'status' => $account->exists ? $account->status : 'disconnected'])->save();
        $this->audit->log('portal.soldly_approved', $account, [], ['portal' => $portal->key], $by);
        Notification::send($agency->principals(), new SoldlyLinkDecided($portal->name, self::APPROVED, null));

        return $this->move($agency, $portal, true, $by);
    }

    public function decline(Agency $agency, Portal $portal, User $by, string $reason): void
    {
        $this->decide($agency, $portal, $by, self::DECLINED, $reason);
    }

    /** Paused by the Soldly team: listings move back to the agency's own account, or wait. */
    public function suspend(Agency $agency, Portal $portal, User $by, string $reason): void
    {
        $this->decide($agency, $portal, $by, self::SUSPENDED, $reason); // the email goes first
        $this->move($agency, $portal, false, $by);
    }

    /**
     * The portal's agent ID for each agent under Soldly's account, so ads show the agent.
     *
     * @param  array<int|string, string|null>  $agentIds
     */
    public function setAgentIds(Agency $agency, Portal $portal, array $agentIds, User $by): void
    {
        $account = AgencyPortalAccount::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('portal_id', $portal->id)->firstOrFail();
        $settings = (array) ($account->settings ?? []);
        $settings['agent_ids'] = $this->cleanIds($agentIds);
        $account->forceFill(['settings' => $settings])->save();
        $this->audit->log('portal.soldly_agent_ids', $account, [], ['portal' => $portal->key, 'count' => count($settings['agent_ids'])], $by);
    }

    /** The agent's ID under Soldly's account on this portal, if the team has added it. */
    public static function agentId(int $agencyId, Portal $portal, int $userId): ?string
    {
        $settings = AgencyPortalAccount::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->where('portal_id', $portal->id)->value('settings');
        $settings = is_string($settings) ? (array) json_decode($settings, true) : (array) $settings;
        $id = ((array) ($settings['agent_ids'] ?? []))[(string) $userId] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * @param  array<int|string, string|null>  $ids
     * @return array<string, string>
     */
    private function cleanIds(array $ids): array
    {
        $clean = [];
        foreach ($ids as $user => $id) {
            $id = trim((string) $id);
            if ($id !== '' && preg_match('/^[A-Za-z0-9_.-]{1,60}$/', $id) === 1) {
                $clean[(string) $user] = $id;
            }
        }

        return $clean;
    }

    private function decide(Agency $agency, Portal $portal, User $by, string $state, string $reason): void
    {
        $account = AgencyPortalAccount::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('portal_id', $portal->id)->firstOrFail();
        $settings = (array) ($account->settings ?? []);
        $settings['soldly'] = $state;
        $settings['soldly_note'] = $reason;
        $account->forceFill(['settings' => $settings])->save();
        $this->audit->log('portal.soldly_'.$state, $account, [], ['portal' => $portal->key, 'reason' => $reason], $by);
        Notification::send($agency->principals(), new SoldlyLinkDecided($portal->name, $state, $reason));
    }

    /** @throws ValidationException */
    private function assertAvailable(Agency $agency, Portal $portal, bool $soldly): void
    {
        if (! self::eligible($portal)) {
            throw ValidationException::withMessages(['via' => "{$portal->name} is only available with your own account."]);
        }
        $house = self::houseAgencyId();
        if ($agency->id === $house) {
            throw ValidationException::withMessages(['via' => ('This is '.Brand::name().'\'s own account.')]);
        }
        if ($soldly && ($house === null || AgencyPortalAccount::query()->withoutGlobalScopes()->where('agency_id', $house)->where('portal_id', $portal->id)->where('status', 'connected')->doesntExist())) {
            throw ValidationException::withMessages(['via' => "Listing on {$portal->name} through ".Brand::name()." isn't available yet. Please use your own account for now."]);
        }
    }

    /**
     * Switch between the agency's own account and Soldly's. Live listings move over: they are
     * sent under the new account, and the old ad comes down once the new one is live.
     */
    private function move(Agency $agency, Portal $portal, bool $soldly, User $by): AgencyPortalAccount
    {
        $house = self::houseAgencyId();

        return DB::transaction(function () use ($agency, $portal, $soldly, $by, $house): AgencyPortalAccount {
            $account = AgencyPortalAccount::query()->withoutGlobalScopes()->lockForUpdate()->firstOrNew(['agency_id' => $agency->id, 'portal_id' => $portal->id]);
            $settings = (array) ($account->settings ?? []);
            $was = ($settings['via'] ?? 'own') === 'soldly';
            if ($was === $soldly && $account->exists) {
                return $account;
            }
            $ownConnected = $account->portal_agency_id !== null && $account->portal_agency_id !== '';
            $settings['via'] = $soldly ? 'soldly' : 'own';
            $account->forceFill([
                'settings' => $settings,
                'status' => $soldly || $ownConnected ? 'connected' : 'disconnected',
                'connected_at' => $soldly || $ownConnected ? ($account->connected_at ?? now()) : null,
            ])->save();
            $this->audit->log('portal.route_changed', $account, ['via' => $was ? 'soldly' : 'own'], ['via' => $settings['via'], 'portal' => $portal->key], $by);

            // Live listings move to the new account; the old ad comes down once the new one is live.
            $oldAgency = $was ? $house : ($ownConnected ? $agency->id : null);
            $states = ListingPortalState::query()->where('portal_id', $portal->id)
                ->whereIn('listing_id', Listing::acrossAgencies()->where('agency_id', $agency->id)->select('id'))
                ->whereIn('status', [PortalListingStatus::Live->value, PortalListingStatus::Queued->value, PortalListingStatus::Sending->value, PortalListingStatus::Rejected->value])
                ->get();
            foreach ($states as $state) {
                $live = $state->status === PortalListingStatus::Live;
                $state->forceFill([
                    'status' => PortalListingStatus::Queued,
                    'attempts' => 0,
                    'moved_from' => $live && $oldAgency !== null ? ['agency_id' => $oldAgency, 'external_id' => $state->external_id] : $state->moved_from,
                    'external_id' => $live ? null : $state->external_id,
                ])->save();
                SendToPortal::dispatch($state->id)->afterCommit();
            }

            return $account;
        });
    }

    /**
     * The licensee line added to an ad sent under Soldly's account, so it always names the agency
     * and its licence (state advertising rules).
     */
    public static function credit(Listing $listing): ?string
    {
        $agency = $listing->agency_id !== null ? Agency::query()->find($listing->agency_id) : null;
        if ($agency === null) {
            return null;
        }
        $agent = $listing->lead_agent_id !== null ? $listing->leadAgent : null;
        $licence = trim((string) $agency->licence_number.' '.(string) $agency->licence_state);
        $who = $agent !== null ? "{$agent->name} of {$agency->name}" : $agency->name;
        $profile = $agent !== null ? AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('user_id', $agent->id)->first() : null;
        $phone = $profile->phone ?? $agency->phone;

        return 'Listed by '.$who.($licence !== '' ? ", licence {$licence}" : '').($phone ? ", {$phone}" : '').(', through '.Brand::name().'.');
    }
}
