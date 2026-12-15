<?php

namespace App\Domain\Sre;

use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\Webhooks\DeliverWebhook;
use App\Domain\Api\Webhooks\WebhookDelivery;
use App\Domain\Api\Webhooks\WebhookEndpoint;
use App\Domain\Partners\Models\Partner;
use App\Domain\Partners\Models\PartnerCommission;
use App\Domain\Partners\Partners;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * socialrealestate.ai members as Soldly referral partners (Sprint 43.2). SRE creates them through its API client,
 * shows each member their link and results in SRE's own dashboard, and gets signed webhooks as things happen.
 * Soldly pays their commission straight to their bank (Stripe Express), like every other partner. Webhooks never
 * carry the referred person's name or email.
 */
class SreReferrers
{
    public const EVENTS = ['referral.lead', 'referral.trial_started', 'referral.converted', 'commission.earned', 'commission.paid'];

    public function __construct(private readonly Partners $partners) {}

    /** Creates the member's partner record, or returns it (details and consent kept up to date). */
    public function forMember(string $accountId, string $name, string $email, string $consentedAt, string $consentVersion): Partner
    {
        $values = ['name' => Str::limit(trim($name), 120, ''), 'email' => Str::lower(trim($email)), 'consented_at' => $consentedAt, 'consent_version' => $consentVersion];
        $existing = Partner::query()->where('sre_account_id', $accountId)->first();
        if ($existing !== null) {
            $existing->forceFill($values)->save();

            return $existing;
        }
        for ($i = 0; $i < 5; $i++) {
            try {
                return Partner::query()->create([...$values, 'kind' => 'sre', 'sre_account_id' => $accountId, 'code' => $this->partners->newCode(), 'status' => 'active']);
            } catch (QueryException) {
                $again = Partner::query()->where('sre_account_id', $accountId)->first();
                if ($again !== null) {
                    return $again;
                }
            }
        }
        throw new \RuntimeException('Could not make a partner code.');
    }

    /** @return array<string, mixed> what SRE shows the member */
    public function present(Partner $partner): array
    {
        $money = fn (string $status) => (int) PartnerCommission::query()->where('partner_id', $partner->id)->where('status', $status)->sum('amount_cents');
        $months = PartnerCommission::query()->where('partner_id', $partner->id)->where('created_at', '>=', now()->subMonths(12)->startOfMonth())
            ->get(['amount_cents', 'created_at'])->groupBy(fn ($c) => $c->created_at->copy()->setTimezone('Australia/Sydney')->format('Y-m'))
            ->map(fn ($rows, $month) => ['month' => $month, 'earned_cents' => (int) $rows->sum('amount_cents')])->sortKeys()->values();

        return [
            'id' => $partner->sre_account_id,
            'status' => $partner->status,
            'code' => $partner->code,
            'link' => $partner->link(),
            'rate_percent' => $this->partners->rateFor($partner),
            'funnel' => $this->partners->funnel($partner),
            'commission' => ['pending_cents' => $money('pending'), 'available_cents' => $money('available'), 'paid_cents' => $money('paid')],
            'by_month' => $months,
            'payout_ready' => $partner->payout_account_ready,
            'currency' => 'AUD',
        ];
    }

    /**
     * Tells SRE something happened for one of its members. Ignores every other kind of partner.
     *
     * @param  array<string, mixed>  $data
     */
    public function notify(Partner $partner, string $type, array $data = []): void
    {
        if ($partner->kind !== 'sre' || ! in_array($type, self::EVENTS, true)) {
            return;
        }
        $client = SreMemberships::apiClient();
        if (! $client instanceof ApiClient || ! $client->isActive() || ! in_array('referrers', $client->scopes, true)) {
            return;
        }
        $id = (string) Str::uuid();
        foreach (WebhookEndpoint::query()->where('api_client_id', $client->id)->whereIn('status', ['active', 'paused'])->get() as $endpoint) {
            $delivery = DB::transaction(fn () => WebhookDelivery::query()->create([
                'webhook_endpoint_id' => $endpoint->id, 'event_id' => $id, 'event_type' => $type, 'next_attempt_at' => now(),
                'payload' => ['id' => $id, 'type' => $type, 'api_version' => $client->api_version, 'created_at' => now()->toIso8601String(),
                    'data' => ['referrer' => $partner->sre_account_id, ...$data]],
            ]));
            if ($endpoint->status === 'active') {
                DeliverWebhook::dispatch($delivery->id);
            }
        }
    }
}
