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
use App\Models\User;
use Illuminate\Support\Facades\DB;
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

        return ($settings['via'] ?? 'own') === 'soldly';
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
        $ids = AgencyPortalAccount::query()->withoutGlobalScopes()->where('portal_id', $portal->id)->where('settings->via', 'soldly')->pluck('agency_id')->all();

        return array_values(array_filter(array_map('intval', $ids), fn (int $id) => $id !== $house));
    }

    /**
     * Switch between the agency's own account and Soldly's. Live listings move over: they are
     * sent under the new account, and the old ad comes down once the new one is live.
     *
     * @throws ValidationException
     */
    public function set(Agency $agency, Portal $portal, bool $soldly, User $by): AgencyPortalAccount
    {
        if (! self::eligible($portal)) {
            throw ValidationException::withMessages(['via' => "{$portal->name} is only available with your own account."]);
        }
        $house = self::houseAgencyId();
        if ($agency->id === $house) {
            throw ValidationException::withMessages(['via' => 'This is Soldly\'s own account.']);
        }
        if ($soldly && ($house === null || AgencyPortalAccount::query()->withoutGlobalScopes()->where('agency_id', $house)->where('portal_id', $portal->id)->where('status', 'connected')->doesntExist())) {
            throw ValidationException::withMessages(['via' => "Listing on {$portal->name} through Soldly isn't available yet. Please use your own account for now."]);
        }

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

        return 'Listed by '.$who.($licence !== '' ? ", licence {$licence}" : '').($phone ? ", {$phone}" : '').', through Soldly.';
    }
}
