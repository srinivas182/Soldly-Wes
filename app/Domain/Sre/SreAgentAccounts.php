<?php

namespace App\Domain\Sre;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Sre\Notifications\SreAccountInvite;
use App\Domain\Syndication\Connectors\PortalUnavailable;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * socialrealestate.ai accounts for agents (Sprint 31.3). Soldly creates one only when the agent says
 * yes, shares only the details shown on the consent screen (Privacy Act, APP 6), labels the profile
 * "Soldly agent", and keeps it in step when the agent's Soldly profile changes. Disconnecting stops
 * Soldly's link; the SRE account stays the agent's.
 */
class SreAgentAccounts
{
    public const LABEL = '{brand} agent';

    /** What is shared, in the words the consent screen uses. */
    public const SHARED = ['name' => 'Name', 'email' => 'Email', 'phone' => 'Mobile', 'licence' => 'Licence number', 'photo_url' => 'Profile photo', 'agency' => 'Agency'];

    public function __construct(
        private readonly SreClient $client,
        private readonly SreMemberships $memberships,
        private readonly AuditLogger $audit,
    ) {}

    private function stub(): bool
    {
        return config('sre.accounts_driver') === 'stub';
    }

    public function available(): bool
    {
        return $this->stub() || $this->client->configured();
    }

    /**
     * The details Soldly would share, shown to the agent before they agree.
     *
     * @return array{name: string, email: string, phone: string|null, licence: string|null, photo_url: string|null, agency: string|null}
     */
    public function details(User $agent, ?Agency $agency): array
    {
        $profile = $agency !== null ? AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('user_id', $agent->id)->first() : null;
        $licence = trim((string) $profile?->licence_number.' '.(string) $profile?->licence_state);

        return [
            'name' => (string) $agent->name,
            'email' => (string) $agent->email,
            'phone' => $profile?->phone,
            'licence' => $licence !== '' ? $licence : null,
            'photo_url' => $profile?->photo_path !== null ? url(Storage::disk('public')->url($profile->photo_path)) : null,
            'agency' => $agency?->name,
        ];
    }

    /**
     * What the agent sees: whether they have an account, and what would be shared.
     *
     * @return array{available: bool, connected: bool, created_by_soldly: bool, account: string|null, details: array<string, string|null>, shared: array<string, string>}
     */
    public function panel(User $agent, ?Agency $agency): array
    {
        $membership = $this->memberships->forUser($agent->id);

        return [
            'available' => $this->available(),
            'connected' => $membership !== null,
            'created_by_soldly' => $membership?->created_by_soldly === true,
            'account' => $membership?->account_name,
            'details' => $this->details($agent, $agency),
            'shared' => self::SHARED,
        ];
    }

    /** A listing waiting for SRE whose lead agent (and agency) has no SRE account yet. */
    public function needsAccount(Listing $listing): bool
    {
        return $listing->agency_id !== null && $listing->lead_agent_id !== null
            && ! SreFeed::excluded($listing) && ! SreFeed::paidBySoldly($listing)
            && $this->memberships->forAgency($listing->agency_id) === null
            && $this->memberships->forUser($listing->lead_agent_id) === null;
    }

    /**
     * Creates the agent's SRE account. Only the agent can agree, for themselves.
     *
     * @throws ValidationException
     */
    public function create(User $agent, ?Agency $agency): SreMembership
    {
        if ($this->memberships->forUser($agent->id) !== null) {
            throw ValidationException::withMessages(['sre' => 'You already have a socialrealestate.ai account connected.']);
        }
        if (! $this->available()) {
            throw ValidationException::withMessages(['sre' => 'socialrealestate.ai accounts are not available yet. Please try again later.']);
        }
        $details = $this->details($agent, $agency);
        try {
            $account = $this->stub()
                ? ['account_id' => 'stub-'.Str::lower((string) Str::ulid()), 'name' => $details['name'], 'plan' => ['code' => 'soldly-agent', 'name' => (Brand::name().' agent'), 'paid' => true, 'status' => 'active']]
                : $this->client->createAccount([...$details, 'label' => Brand::text(self::LABEL), 'partner' => 'soldly']);
        } catch (PortalUnavailable $e) {
            throw ValidationException::withMessages(['sre' => $e->getMessage()]);
        }

        $membership = SreMembership::query()->create([
            'user_id' => $agent->id,
            'account_id' => (string) $account['account_id'],
            'account_name' => is_string($account['name'] ?? null) ? $account['name'] : $details['name'],
            'linked_by' => $agent->id,
            'consented_at' => now(),
            'shared' => array_keys(array_filter($details, fn ($v) => $v !== null)),
            'created_by_soldly' => true,
            'profile_synced_at' => now(),
        ]);
        $this->memberships->applyPlan($membership, $account);
        $this->audit->log('sre.agent_account_created', $membership, [], ['shared' => $membership->shared], $agent);

        return $membership;
    }

    /** Sends the agent's changed profile to SRE (for accounts Soldly created). */
    public function syncProfile(User $agent): bool
    {
        $membership = $this->memberships->forUser($agent->id);
        if ($membership === null || ! $membership->created_by_soldly || $this->stub()) {
            if ($membership !== null && $membership->created_by_soldly) {
                $membership->forceFill(['profile_synced_at' => now()])->save();
            }

            return false;
        }
        $profile = AgentProfile::query()->withoutGlobalScopes()->where('user_id', $agent->id)->first();
        $agency = $profile !== null ? Agency::query()->find($profile->agency_id) : null;
        $this->client->updateAccount($membership->account_id, [...$this->details($agent, $agency), 'label' => Brand::text(self::LABEL)]);
        $membership->forceFill(['profile_synced_at' => now()])->save();

        return true;
    }

    /** Stops Soldly's link. The SRE account stays the agent's. */
    public function disconnect(User $agent): void
    {
        $membership = $this->memberships->forUser($agent->id);
        if ($membership !== null) {
            $this->memberships->unlink($membership, $agent);
        }
    }

    /**
     * A principal invites the agency's agents who have no SRE account. Each still agrees for themselves.
     *
     * @return int how many were invited
     */
    public function invite(Agency $agency, User $by): int
    {
        $invited = 0;
        AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->with('user')->get()
            ->each(function (AgentProfile $profile) use ($agency, $by, &$invited): void {
                if ($profile->user === null || $profile->user->id === $by->id || $this->memberships->forUser($profile->user->id) !== null) {
                    return;
                }
                $profile->user->notify(new SreAccountInvite($agency->name, (string) $by->name));
                $invited++;
            });
        $this->audit->log('sre.agents_invited', $agency, [], ['count' => $invited], $by);

        return $invited;
    }
}
