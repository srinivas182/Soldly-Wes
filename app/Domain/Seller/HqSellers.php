<?php

namespace App\Domain\Seller;

use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * HQ's view of the home owners who sell with the platform directly (Sprint 69.6): the Sellers list, each seller's
 * whole story on one page, and the assisted sellers waiting for an agency. Reads what already exists.
 */
class HqSellers
{
    /** Order statuses that count as money in. */
    private const PAID = [OrderStatus::Paid, OrderStatus::PartlyRefunded];

    /** @return array<string, mixed> one page of sellers, as the paginator's array (data, links, totals) */
    public function list(string $q = '', string $stage = ''): array
    {
        $sellers = Listing::acrossAgencies()->whereNull('agency_id')->whereNotNull('seller_id')
            ->when($stage !== '', fn ($w) => $w->where('status', $stage))->select('seller_id');

        $page = User::query()
            ->whereIn('id', $sellers)
            ->when($q !== '', fn (Builder $w) => $w->where(fn ($x) => $x->where('name', 'ilike', "%{$q}%")->orWhere('email', 'ilike', "%{$q}%")))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return $page->through(function (User $u): array {
            $latest = Listing::acrossAgencies()->whereNull('agency_id')->where('seller_id', $u->id)->with('package:id,name')->latest('id')->first();

            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'listings' => Listing::acrossAgencies()->whereNull('agency_id')->where('seller_id', $u->id)->count(),
                // Sprint 70.8: buyer leads across the seller's private listings.
                'leads' => Enquiry::query()->whereIn('listing_id', Listing::acrossAgencies()->whereNull('agency_id')->where('seller_id', $u->id)->select('id'))->count(),
                'latest' => $latest === null ? null : [
                    'address' => $latest->displayAddress(),
                    'status' => $latest->status->label(),
                    'package' => $latest->package?->name,
                ],
                'paid_cents' => (int) Order::query()->whereNull('agency_id')->where('user_id', $u->id)->whereIn('status', self::PAID)->sum('total_cents'),
                'agency' => $this->connectedAgency($u->email),
                'joined' => $u->created_at?->toIso8601String(),
            ];
        })->toArray();
    }

    /** @return array<string, mixed> one seller's whole story */
    public function show(User $seller): array
    {
        $listings = Listing::acrossAgencies()->whereNull('agency_id')->where('seller_id', $seller->id)->with('package:id,name')->latest('id')->get();

        return [
            'seller' => [
                'id' => $seller->id, 'name' => $seller->name, 'email' => $seller->email,
                'phone' => $seller->getAttribute('phone'), 'joined' => $seller->created_at?->toIso8601String(),
            ],
            'listings' => $listings->map(fn (Listing $l) => [
                'id' => $l->id,
                'public_id' => $l->public_id,
                'address' => $l->displayAddress(),
                'status' => $l->status->label(),
                'package' => $l->package?->name,
                'created' => $l->created_at?->toIso8601String(),
                'enquiries' => Enquiry::query()->where('listing_id', $l->id)->count(),
                'unanswered' => Enquiry::query()->where('listing_id', $l->id)->where('status', EnquiryStatus::New)->whereNull('first_replied_at')->count(),
            ])->values()->all(),
            'orders' => Order::query()->whereNull('agency_id')->where('user_id', $seller->id)->latest('id')->limit(20)->get()
                ->map(fn (Order $o) => [
                    'id' => $o->public_id, 'kind' => $o->kind->value, 'status' => $o->status->value,
                    'total_cents' => $o->total_cents, 'refunded_cents' => $o->refunded_cents, 'created' => $o->created_at->toIso8601String(),
                ])->values()->all(),
            'assisted' => AppraisalMatch::query()->where('email', $seller->email)->with('suburb:id,name,state')->latest('id')->get()
                ->map(fn (AppraisalMatch $m) => $this->assistedRow($m, now()))->values()->all(),
            'questions' => PartnerEnquiry::query()->where('type', EnquiryType::Seller)->where('email', $seller->email)->latest('id')->limit(10)->get()
                ->map(fn (PartnerEnquiry $e) => ['id' => $e->id, 'message' => (string) $e->message, 'status' => $e->status->value, 'received' => $e->created_at->toIso8601String()])
                ->values()->all(),
        ];
    }

    /**
     * Every assisted seller, newest first, with the agencies connected to each (Sprint 69.6).
     *
     * @return array<string, mixed> one page, as the paginator's array
     */
    public function assisted(string $filter = '', string $q = ''): array
    {
        $now = now();

        return AppraisalMatch::query()->with(['suburb:id,name,state'])
            ->when($filter === 'nobody', fn ($w) => $w->where('status', 'open')->where('accepted_count', 0)->where('due_at', '<=', $now))
            ->when($filter === 'waiting', fn ($w) => $w->where('status', 'open')->where('accepted_count', 0)->where('due_at', '>', $now))
            ->when($filter === 'connected', fn ($w) => $w->where('accepted_count', '>', 0))
            ->when($filter === 'closed', fn ($w) => $w->where('status', '!=', 'open')->where('accepted_count', 0))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'ilike', "%{$q}%")->orWhere('email', 'ilike', "%{$q}%")->orWhere('address', 'ilike', "%{$q}%")))
            ->latest('id')->paginate(25)->withQueryString()
            ->through(fn (AppraisalMatch $m) => $this->assistedRow($m, $now))->toArray();
    }

    /**
     * Agencies asking for a lead fee back because the seller couldn't be reached (Sprint 70.1), oldest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function creditRequests(): array
    {
        return AppraisalMatchAgent::query()->where('credit_status', 'requested')->with(['agency:id,name', 'user:id,name', 'appraisalMatch.suburb'])
            ->oldest('credit_requested_at')->get()
            ->map(fn (AppraisalMatchAgent $o) => [
                'id' => $o->id,
                'agency' => $o->agency->name,
                'agent' => $o->user->name,
                'seller' => $o->appraisalMatch->name,
                'email' => $o->appraisalMatch->email,
                'phone' => $o->appraisalMatch->phone,
                'suburb' => "{$o->appraisalMatch->suburb->name} {$o->appraisalMatch->suburb->state}",
                'fee_cents' => (int) $o->fee_cents,
                'reason' => (string) $o->credit_reason,
                'accepted' => $o->answered_at?->toIso8601String(),
                'requested' => $o->credit_requested_at?->toIso8601String(),
            ])->values()->all();
    }

    /** @return array<string, int> how many assisted sellers are in each state, for the filter tabs */
    public function assistedCounts(): array
    {
        $now = now();

        return [
            'nobody' => AppraisalMatch::query()->where('status', 'open')->where('accepted_count', 0)->where('due_at', '<=', $now)->count(),
            'waiting' => AppraisalMatch::query()->where('status', 'open')->where('accepted_count', 0)->where('due_at', '>', $now)->count(),
            'connected' => AppraisalMatch::query()->where('accepted_count', '>', 0)->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function assistedRow(AppraisalMatch $m, Carbon $now): array
    {
        $accepted = AppraisalMatchAgent::query()->where('appraisal_match_id', $m->id)->where('status', 'accepted')->with('agency:id,name')->get();
        $agencies = $accepted->map(fn (AppraisalMatchAgent $a) => $a->agency->name)->unique()->values()->all();

        return [
            'id' => $m->id,
            'name' => $m->name,
            'email' => $m->email,
            'phone' => $m->phone,
            'address' => $m->address,
            'suburb' => "{$m->suburb->name} {$m->suburb->state}",
            'type' => $m->property_type,
            'timing' => $m->timing,
            'message' => $m->message,
            'status' => HqPrivateSelling::assistedStatus($m, $now),
            'agencies' => $agencies,
            'fee_cents' => (int) $accepted->sum('fee_cents'), // Sprint 70.1: what the agency paid HQ for this lead
            'received' => $m->created_at?->toIso8601String(),
            'closes' => $m->closes_at->toIso8601String(),
        ];
    }

    private function connectedAgency(string $email): ?string
    {
        $match = AppraisalMatch::query()->where('email', $email)->where('accepted_count', '>', 0)->latest('id')->first();
        if ($match === null) {
            return null;
        }

        return AppraisalMatchAgent::query()->where('appraisal_match_id', $match->id)->where('status', 'accepted')->with('agency:id,name')->first()?->agency->name;
    }
}
