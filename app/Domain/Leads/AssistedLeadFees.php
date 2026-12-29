<?php

namespace App\Domain\Leads;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Leads\Notifications\AppraisalMatchOffered;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\BusinessHours;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Paid assisted leads (Sprint 70.1, owner model of 29 Dec 2026). A home owner asks for a local agent; verified agents
 * who cover the suburb are told; the first to accept gets the seller to themselves and their agency pays HQ's lead
 * fee on its next invoice. If the seller can't be reached, the agency asks for the fee back; when HQ agrees, the fee
 * is credited and the seller is offered to the other agents again. A fee of $0 keeps leads free, shared by three.
 */
class AssistedLeadFees
{
    public const SETTING = 'assisted_leads.fee_cents';

    /** Before GST. */
    public const DEFAULT_FEE_CENTS = 9900;

    /** How long after accepting an agency can ask for the fee back. */
    public const CREDIT_DAYS = 14;

    public function __construct(private readonly Settings $settings, private readonly StripeClient $stripe, private readonly AuditLogger $audit) {}

    /** HQ's fee before GST. */
    public function feeCents(): int
    {
        return max(0, (int) $this->settings->get(self::SETTING, self::DEFAULT_FEE_CENTS));
    }

    /** What the agency pays, including GST. */
    public function chargeCents(): int
    {
        return Gst::add($this->feeCents());
    }

    /** "$108.90", or "$99" for whole dollars. */
    public static function price(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    /** The fee as agencies see it: "$108.90 including GST" (or without, when GST isn't charged). */
    public function label(): string
    {
        return self::price($this->chargeCents()).(Gst::charged() ? ' including GST' : '');
    }

    public function paid(): bool
    {
        return $this->feeCents() > 0;
    }

    public function setFee(int $cents, User $by): void
    {
        $before = $this->feeCents();
        $this->settings->set(self::SETTING, max(0, $cents));
        $this->audit->log('assisted_leads.fee_changed', null, ['fee_cents' => $before], ['fee_cents' => max(0, $cents)], $by);
    }

    /** Called inside the accept transaction: the offer now owes the fee. */
    public function owe(AppraisalMatchAgent $offer): void
    {
        if (! $this->paid()) {
            return;
        }
        $offer->forceFill(['fee_cents' => $this->chargeCents(), 'fee_status' => 'due']);
    }

    /** Adds a due fee to the agency's next Stripe invoice. Without a card on file it waits, like portal launches. */
    public function bill(AppraisalMatchAgent $offer): bool
    {
        $agency = Agency::query()->find($offer->agency_id);
        if ($offer->fee_status !== 'due' || $agency === null || $agency->stripe_customer_id === null || ! $this->stripe->configured()) {
            return false;
        }
        $match = AppraisalMatch::query()->with('suburb')->find($offer->appraisal_match_id);
        try {
            $item = $this->stripe->post('/v1/invoiceitems', [
                'customer' => $agency->stripe_customer_id,
                'amount' => (int) $offer->fee_cents,
                'currency' => 'aud',
                'description' => 'Seller lead from '.Brand::name().': '.($match === null ? 'home owner' : "{$match->name}, {$match->suburb->name}"),
            ], idempotencyKey: 'soldly-lead-'.$offer->id);
        } catch (Throwable $e) {
            Log::warning('Lead fee not billed yet', ['offer' => $offer->id, 'error' => $e->getMessage()]);

            return false;
        }
        $offer->forceFill(['fee_status' => 'charged', 'stripe_invoice_item' => (string) ($item['id'] ?? '')])->save();

        return true;
    }

    /** Bills fees still waiting for a card on file (daily). */
    public function billDue(): int
    {
        $billed = 0;
        AppraisalMatchAgent::query()->where('fee_status', 'due')->orderBy('id')->each(function (AppraisalMatchAgent $offer) use (&$billed): void {
            if ($this->bill($offer)) {
                $billed++;
            }
        });

        return $billed;
    }

    /** Whether this agent can still ask for the fee back. */
    public function canAskForCredit(AppraisalMatchAgent $offer): bool
    {
        return $offer->status === 'accepted' && in_array($offer->fee_status, ['due', 'charged'], true) && $offer->credit_status === null
            && $offer->answered_at !== null && $offer->answered_at->gte(now()->subDays(self::CREDIT_DAYS));
    }

    public function askForCredit(AppraisalMatchAgent $offer, User $agent, string $reason): bool
    {
        abort_unless($offer->user_id === $agent->id, 403);
        if (! $this->canAskForCredit($offer)) {
            return false;
        }
        $offer->forceFill(['credit_status' => 'requested', 'credit_reason' => trim($reason), 'credit_requested_at' => now()])->save();
        $this->audit->log('assisted_leads.credit_requested', $offer->appraisalMatch, [], ['offer_id' => $offer->id], $agent);

        return true;
    }

    /**
     * HQ agrees: the fee is credited (or never billed) and the seller is offered to the other agents again, so they
     * still get help. HQ refuses: the fee stands.
     */
    public function decide(AppraisalMatchAgent $offer, bool $credit, User $by): void
    {
        if ($offer->credit_status !== 'requested') {
            return;
        }
        if (! $credit) {
            $offer->forceFill(['credit_status' => 'refused', 'credit_decided_at' => now()])->save();
            $this->audit->log('assisted_leads.credit_refused', $offer->appraisalMatch, [], ['offer_id' => $offer->id], $by);

            return;
        }

        $reoffered = DB::transaction(function () use ($offer): array {
            $offer = AppraisalMatchAgent::query()->lockForUpdate()->findOrFail($offer->id);
            if ($offer->fee_status === 'charged') {
                $this->creditInvoice($offer);
            }
            $offer->forceFill([
                'fee_status' => $offer->fee_status === 'charged' ? 'credited' : 'waived',
                'credit_status' => 'credited', 'credit_decided_at' => now(), 'status' => 'released',
            ])->save();

            return $this->reopen($offer);
        });
        $this->audit->log('assisted_leads.credited', $offer->appraisalMatch, [], ['offer_id' => $offer->id, 'reoffered' => count($reoffered)], $by);
        $match = AppraisalMatch::query()->findOrFail($offer->appraisal_match_id);
        foreach (AppraisalMatchAgent::query()->whereIn('id', $reoffered)->with('user')->get() as $again) {
            $again->user->notify(new AppraisalMatchOffered($match));
        }
    }

    /**
     * Opens the request again for every agent of another agency who was offered it, so the seller still gets help.
     *
     * @return array<int, int> the offers made again
     */
    public function reopen(AppraisalMatchAgent $released): array
    {
        $match = AppraisalMatch::query()->with('suburb')->lockForUpdate()->findOrFail($released->appraisal_match_id);
        $match->forceFill([
            'status' => 'open',
            'accepted_count' => max(0, $match->accepted_count - 1),
            'due_at' => BusinessHours::addMinutes(now(), AppraisalMatches::NOBODY_YET_MINUTES, $match->suburb->state),
            'closes_at' => now()->addDays(AppraisalMatches::OPEN_DAYS),
            'owner_told_at' => null,
        ])->save();
        $ids = AppraisalMatchAgent::query()->where('appraisal_match_id', $match->id)->where('agency_id', '!=', $released->agency_id)
            ->where('status', 'taken')->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        AppraisalMatchAgent::query()->whereIn('id', $ids)->update(['status' => 'offered', 'answered_at' => null, 'updated_at' => now()]);

        return $ids;
    }

    private function creditInvoice(AppraisalMatchAgent $offer): void
    {
        $agency = Agency::query()->find($offer->agency_id);
        if ($agency === null || $agency->stripe_customer_id === null) {
            return;
        }
        // A negative line on the next invoice; works whether or not the first one was already paid.
        $this->stripe->post('/v1/invoiceitems', [
            'customer' => $agency->stripe_customer_id,
            'amount' => -1 * (int) $offer->fee_cents,
            'currency' => 'aud',
            'description' => 'Seller lead fee credited: the seller could not be reached',
        ], idempotencyKey: 'soldly-lead-credit-'.$offer->id);
    }
}
