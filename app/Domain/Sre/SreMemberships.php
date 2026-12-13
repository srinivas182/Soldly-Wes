<?php

namespace App\Domain\Sre;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Syndication\Connectors\PortalUnavailable;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Linking agencies and private sellers to their socialrealestate.ai accounts, keeping their plan
 * up to date, and what membership switches on: SRE's access to their listings and the member
 * price.
 */
class SreMemberships
{
    public function __construct(
        private readonly SreClient $client,
        private readonly SreDiscounts $discounts,
        private readonly AuditLogger $audit,
    ) {}

    public function forAgency(int $agencyId): ?SreMembership
    {
        return SreMembership::query()->where('agency_id', $agencyId)->first();
    }

    public function forUser(int $userId): ?SreMembership
    {
        return SreMembership::query()->where('user_id', $userId)->first();
    }

    /** Whether a listing belongs to a member: the listing's agency, or its private seller. */
    public function memberFor(Listing $listing): ?SreMembership
    {
        $owners = [
            $listing->agency_id !== null ? $this->forAgency($listing->agency_id) : null,
            $listing->seller_id !== null ? $this->forUser($listing->seller_id) : null,
            // The lead agent's own SRE account (Sprint 31.3).
            $listing->agency_id !== null && $listing->lead_agent_id !== null ? $this->forUser($listing->lead_agent_id) : null,
        ];
        foreach ($owners as $membership) {
            if ($membership !== null && $membership->isMember()) {
                return $membership;
            }
        }

        return null;
    }

    /**
     * Link the SRE account the person just signed in to.
     *
     * @param  array{account_id: string, type: string, name: string|null}  $account
     *
     * @throws ValidationException|PortalUnavailable
     */
    public function link(Agency|User $owner, array $account, User $by): SreMembership
    {
        $existing = SreMembership::query()->where('account_id', $account['account_id'])->first();
        $ownerKey = $owner instanceof Agency ? ['agency_id' => $owner->id] : ['user_id' => $owner->id];
        if ($existing !== null && ($owner instanceof Agency ? $existing->agency_id !== $owner->id : $existing->user_id !== $owner->id)) {
            throw ValidationException::withMessages(['sre' => 'That socialrealestate.ai account is already linked to someone else on '.Brand::name().'.']);
        }
        $membership = SreMembership::query()->firstOrNew($ownerKey);
        $membership->forceFill(['account_id' => $account['account_id'], 'account_name' => $account['name'], 'linked_by' => $by->id]);
        $this->applyPlan($membership, $this->client->account($account['account_id']) ?? []);
        $this->audit->log('sre.linked', $membership, [], ['account_id' => $account['account_id'], 'paid' => $membership->paid], $by);

        return $membership;
    }

    public function unlink(SreMembership $membership, User $by): void
    {
        $membership->forceFill(['paid' => false, 'plan_status' => 'cancelled', 'lapsed_at' => now()->subYears(1)]);
        $this->sync($membership);
        $this->audit->log('sre.unlinked', $membership, ['account_id' => $membership->account_id], [], $by);
        $membership->delete();
    }

    /**
     * Store the plan from SRE (an account lookup or an account.plan_changed event), then switch
     * member benefits on or off to match.
     *
     * @param  array<string, mixed>  $account
     */
    public function applyPlan(SreMembership $membership, array $account): void
    {
        /** @var array<string, mixed> $plan */
        $plan = is_array($account['plan'] ?? null) ? $account['plan'] : [];
        $status = in_array($plan['status'] ?? null, ['active', 'past_due', 'cancelled'], true) ? (string) $plan['status'] : ($account === [] ? 'cancelled' : 'active');
        $wasMember = $membership->exists && $membership->isMember();
        $membership->forceFill([
            'account_name' => is_string($account['name'] ?? null) ? $account['name'] : $membership->account_name,
            'plan_code' => is_string($plan['code'] ?? null) ? $plan['code'] : null,
            'plan_name' => is_string($plan['name'] ?? null) ? $plan['name'] : null,
            'paid' => (bool) ($plan['paid'] ?? false),
            'plan_status' => $status,
            'renews_at' => is_string($plan['renews_at'] ?? null) ? $plan['renews_at'] : null,
            'listing_quota' => is_array($account['listing_quota'] ?? null) ? $account['listing_quota'] : null,
            'lapsed_at' => $status === 'active' ? null : ($membership->lapsed_at ?? now()),
            'checked_at' => now(),
        ])->save();
        $this->sync($membership);

        // The agency's SRE account lapsed: its SRE feed, and that price, end at the next billing date (Sprint 31.4).
        if ($wasMember && ! $membership->isMember() && $membership->agency_id !== null) {
            $agency = Agency::query()->find($membership->agency_id);
            if ($agency !== null && $agency->sre_feed) {
                app(AgencyBilling::class)->setSreFeed($agency, false, null, lapsed: true);
            }
        }
    }

    /** Daily: check every linked account with SRE. Returns how many changed membership. */
    public function refreshAll(): int
    {
        $changed = 0;
        foreach (SreMembership::query()->orderBy('id')->cursor() as $membership) {
            $before = $membership->isMember();
            try {
                $this->applyPlan($membership, $this->client->account($membership->account_id) ?? []);
            } catch (Throwable $e) {
                report($e);

                continue;
            }
            $changed += $before !== $membership->isMember() ? 1 : 0;
        }

        return $changed;
    }

    /**
     * What the agency or seller sees about socialrealestate.ai.
     *
     * @return array{configured: bool, connected: bool, member: bool, account: string|null, summary: string|null, quota: array{used?: int, limit?: int}|null, agency_percent: int, seller_percent: int}
     */
    public function panel(?SreMembership $membership): array
    {
        return [
            'configured' => $this->client->configured(),
            'connected' => $membership !== null,
            'member' => $membership?->isMember() === true,
            'account' => $membership?->account_name,
            'summary' => $membership?->summary(),
            'quota' => $membership?->listing_quota,
            'agency_percent' => $this->discounts->agencyPercent(),
            'seller_percent' => $this->discounts->sellerPercent(),
        ];
    }

    /** The SRE partner client (set up by soldly:sre:install). */
    public static function apiClient(): ?ApiClient
    {
        $portal = Portal::query()->where('connector', 'sre')->value('id');

        return $portal === null ? null : ApiClient::query()->whereNull('agency_id')->where('portal_id', $portal)->first();
    }

    /** Membership on: SRE may read the owner's listings, and the member price applies. Off: both stop. */
    private function sync(SreMembership $membership): void
    {
        $client = self::apiClient();
        if ($client !== null) {
            $key = ['api_client_id' => $client->id, 'agency_id' => $membership->agency_id, 'user_id' => $membership->user_id];
            if ($membership->isMember()) {
                if (! DB::table('api_client_grants')->where($key)->exists()) {
                    DB::table('api_client_grants')->insert($key + ['created_at' => now(), 'updated_at' => now()]);
                }
            } else {
                DB::table('api_client_grants')->where($key)->delete();
            }
        }
        try {
            $this->discounts->syncAgency($membership);
        } catch (Throwable $e) {
            report($e); // retried by the daily check
        }
    }
}
