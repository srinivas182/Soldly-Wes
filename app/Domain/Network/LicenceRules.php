<?php

namespace App\Domain\Network;

use App\Domain\Network\Models\Network;
use App\Domain\Network\Models\NetworkLicensee;
use App\Domain\Network\Models\NetworkMember;

/**
 * Checks an agent's licence against their state's rules before the network approves them
 * (Sprint 18.1). The rules live in config/network.php; problems are plain sentences.
 */
class LicenceRules
{
    /** @return array<string, array{name: string, regulator: string, own: list<string>, registered: string}> Australian states, and US states when the network works there (Sprint 18.5) */
    public static function states(?int $agencyId = null): array
    {
        /** @var array<string, array{name: string, regulator: string, own: list<string>, registered: string}> $states */
        $states = (array) config('network.states');
        $network = $agencyId !== null ? Network::query()->where('agency_id', $agencyId)->first() : null;
        if ($network !== null && in_array('US', $network->countries ?? ['AU'], true)) {
            $own = array_values(array_map('strval', (array) config('countries.US.licence.own')));
            $registered = (string) config('countries.US.licence.registered');
            foreach ((array) config('countries.US.states') as $code => $name) {
                $states['US-'.$code] = ['name' => ((string) $name).' (US)', 'regulator' => ((string) $name).' real estate commission', 'own' => $own, 'registered' => $registered];
            }
        }

        return $states;
    }

    /** The country a state code belongs to: US states are stored as US-TX and so on. */
    public static function country(string $state): string
    {
        return str_starts_with($state, 'US-') ? 'US' : 'AU';
    }

    /** @return list<string> */
    public function problems(NetworkMember $member): array
    {
        $states = self::states($member->agency_id);
        $rules = $states[$member->state] ?? null;
        if ($rules === null) {
            return ['Choose the state the licence is for.'];
        }

        $problems = [];
        if ($member->licence_basis === 'own') {
            if (! in_array($member->licence_kind, $rules['own'], true)) {
                $problems[] = "In {$rules['name']}, choose one of: ".implode(', ', $rules['own']).'.';
            }
        } else {
            if ($member->licence_kind !== $rules['registered']) {
                $problems[] = "In {$rules['name']}, registration under the network is a {$rules['registered']}.";
            }
            if (filled($member->other_agency)) {
                $problems[] = "Someone with a {$rules['registered']} can only work for one agency. They need to leave {$member->other_agency}, or join with their own licence.";
            }
            if (NetworkLicensee::query()->where('agency_id', $member->agency_id)->where('state', $member->state)->doesntExist()) {
                $problems[] = "Add the network's licensee in charge for {$member->state} first: they supervise agents registered there.";
            }
        }
        if ($member->licence_expires_at->endOfDay()->isPast()) {
            $problems[] = 'The licence or registration has expired.';
        }
        if ($member->pi_expires_at !== null && $member->pi_expires_at->endOfDay()->isPast()) {
            $problems[] = 'The professional indemnity insurance has expired.';
        }

        return $problems;
    }
}
