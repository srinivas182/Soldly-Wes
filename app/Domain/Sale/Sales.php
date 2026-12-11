<?php

namespace App\Domain\Sale;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Models\SaleMilestone;
use App\Domain\Sale\Models\SaleParty;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Vault\Models\DisclosureLink;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sales in progress. A sale opens when an offer is accepted, with the steps that apply to its
 * state and conditions, and ends when it settles or falls through. SoldSolo never ends a contract:
 * it records what the parties do.
 */
class Sales
{
    public function __construct(private readonly AuditLogger $audit, private readonly Outbox $outbox) {}

    /** Open the sale for an accepted offer (once). */
    public function open(Offer $offer): Sale
    {
        return DB::transaction(function () use ($offer): Sale {
            // A replayed event never opens a second sale for the same offer, even after settlement.
            $existing = Sale::query()->where('offer_id', $offer->id)->whereIn('status', ['open', 'unconditional', 'settled'])->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }
            $listing = $offer->listing()->firstOrFail();
            $version = $offer->current()->firstOrFail();
            $sale = Sale::query()->create([
                'listing_id' => $listing->id,
                'agency_id' => $listing->agency_id,
                'offer_id' => $offer->id,
                'offer_version_id' => $version->id,
                'buyer_contact_id' => $offer->contact_id,
                'state' => strtoupper((string) $listing->state),
                'price_cents' => $version->price_cents,
                'status' => 'open',
            ]);
            foreach (self::steps($sale) as $key => $label) {
                SaleMilestone::query()->create(['sale_id' => $sale->id, 'key' => $key]);
            }
            // The seller's conveyancer, invited before listing, joins the sale.
            SaleParty::query()->where('listing_id', $listing->id)->whereNull('sale_id')->whereNull('revoked_at')->update(['sale_id' => $sale->id]);
            $this->audit->log('sale.created', $listing, [], ['sale' => $sale->id, 'offer' => $offer->id, 'price' => $sale->price_cents]);
            $this->outbox->record('sale', $sale->id, 'sale.created', ['listing_id' => $listing->id, 'offer_id' => $offer->id], $listing->agency_id);

            return $sale->refresh(); // with the table's defaults (show_price), for anything that follows in the same request
        });
    }

    /**
     * Unconditional: the listing shows as sold on SoldSolo and the portals (Sprint 8 decision 8), with
     * the price only if the seller chose to show it.
     */
    public function unconditional(Sale $sale, ?User $by = null): void
    {
        $sale->forceFill(['status' => 'unconditional', 'unconditional_at' => now()])->save();
        $listing = $sale->listing;
        if ($listing->status->canMoveTo(ListingStatus::Sold)) {
            $listing->sold_price = intdiv($sale->price_cents, 100);
            $listing->sold_price_disclosed = $sale->show_price;
            $listing->moveTo(ListingStatus::Sold);
            $this->audit->log('listing.status_changed', $listing, ['status' => 'under_offer'], ['status' => 'sold', 'by' => 'sale unconditional'], $by);
        }
        $this->outbox->record('sale', $sale->id, 'sale.unconditional', ['listing_id' => $sale->listing_id], $sale->agency_id);
    }

    /** Settled: the sale closes, and links for conveyancers and buyers wind down. */
    public function settled(Sale $sale, Carbon $at, ?User $by = null): void
    {
        if ($sale->status === 'open') {
            $this->unconditional($sale, $by);
        }
        $sale->forceFill(['status' => 'settled', 'settled_at' => $at])->save();
        SaleParty::query()->where('sale_id', $sale->id)->whereNull('revoked_at')->update(['expires_at' => $at->copy()->addDays((int) config('sale.conveyancer_link_days', 60))]);
        DisclosureLink::query()->where('listing_id', $sale->listing_id)->whereNull('revoked_at')->update(['expires_at' => $at->copy()->addDays((int) config('sale.buyer_link_days', 30))]);
        $this->audit->log('sale.settled', $sale->listing, [], ['sale' => $sale->id], $by);
        $this->outbox->record('sale', $sale->id, 'sale.settled', ['listing_id' => $sale->listing_id], $sale->agency_id);
    }

    /** The seller chooses whether the sold price shows on SoldSolo and the portals. */
    public function showPrice(Sale $sale, bool $show, ?User $by): void
    {
        $sale->forceFill(['show_price' => $show])->save();
        $listing = $sale->listing;
        if ($listing->status === ListingStatus::Sold) {
            $listing->sold_price_disclosed = $show;
            $listing->save();
        }
        $this->audit->log('sale.show_price', $listing, [], ['show' => $show], $by);
    }

    /** The sale fell through: Sprint 7 puts the listing back on the market. */
    public function fellThrough(Offer $offer, ?string $reason = null): void
    {
        $sale = Sale::query()->where('offer_id', $offer->id)->whereIn('status', ['open', 'unconditional'])->first();
        if ($sale === null) {
            return;
        }
        $sale->forceFill(['status' => 'fell_through', 'fell_through_at' => now()])->save();
        $this->audit->log('sale.fell_through', $sale->listing, [], ['sale' => $sale->id, 'reason' => $reason]);
        $this->outbox->record('sale', $sale->id, 'sale.fell_through', ['listing_id' => $sale->listing_id], $sale->agency_id);
    }

    /** The active sale on a listing, if there is one. */
    public function current(Listing $listing): ?Sale
    {
        return Sale::query()->where('listing_id', $listing->id)->whereIn('status', ['open', 'unconditional'])->latest('id')->first();
    }

    /** The latest sale on a listing, active or not. */
    public function latest(Listing $listing): ?Sale
    {
        return Sale::query()->where('listing_id', $listing->id)->latest('id')->first();
    }

    /**
     * The steps for this sale: by state and by the accepted offer's conditions.
     *
     * @return array<string, string>
     */
    public static function steps(Sale $sale): array
    {
        $conditions = array_column($sale->version->conditions ?? [], 'type');
        $steps = [];
        foreach ((array) config('sale.milestones') as $key => $step) {
            if (isset($step['states']) && ! in_array($sale->state, $step['states'], true)) {
                continue;
            }
            if (isset($step['condition']) && ! in_array($step['condition'], $conditions, true)) {
                continue;
            }
            $steps[$key] = $step['label'];
        }

        return $steps;
    }

    /**
     * Mark a step done (or not), or set its due date, by a person in a role.
     *
     * @param  array{done?: bool, done_at?: string|null, due_at?: string|null, note?: string|null}  $change
     *
     * @throws ValidationException
     */
    public function update(Sale $sale, string $key, array $change, string $by, string $role, ?User $user = null): SaleMilestone
    {
        if (! $sale->isActive() && $key !== 'keys') {
            throw ValidationException::withMessages(['milestone' => 'This sale is no longer in progress.']);
        }
        $milestone = SaleMilestone::query()->where('sale_id', $sale->id)->where('key', $key)->first();
        if ($milestone === null) {
            throw ValidationException::withMessages(['milestone' => 'That step isn\'t part of this sale.']);
        }
        $before = ['due_at' => $milestone->due_at?->toIso8601String(), 'done_at' => $milestone->done_at?->toIso8601String()];
        $zone = (string) (config('sale.timezones.'.$sale->state) ?? 'Australia/Sydney');

        if (array_key_exists('due_at', $change)) {
            $milestone->due_at = filled($change['due_at']) ? Carbon::parse((string) $change['due_at'], $zone)->utc() : null;
            $milestone->source = $role === 'seller' ? 'seller' : ($role === 'conveyancer' ? 'conveyancer' : 'agent');
        }
        if (array_key_exists('done', $change)) {
            $at = filled($change['done_at'] ?? null) ? Carbon::parse((string) $change['done_at'], $zone)->utc() : now();
            if ($at->isFuture()) {
                throw ValidationException::withMessages(['done_at' => 'A step can\'t be done in the future.']);
            }
            $milestone->done_at = $change['done'] ? $at : null;
            $milestone->done_by = $change['done'] ? $by : null;
            $milestone->done_role = $change['done'] ? $role : null;
        }
        if (array_key_exists('note', $change)) {
            $milestone->note = $change['note'];
        }
        $milestone->save();

        if (in_array($key, ['contract_signed', 'exchanged'], true)) {
            app(SaleDates::class)->recalculate($sale);
        }
        if ($key === 'unconditional' && $milestone->done_at !== null && $sale->status === 'open') {
            $this->unconditional($sale, $user);
        }
        if ($key === 'settled' && $milestone->done_at !== null && $sale->isActive()) {
            $this->settled($sale, $milestone->done_at, $user);
        }

        $this->audit->log('sale.milestone', $sale->listing, $before, ['sale' => $sale->id, 'key' => $key, 'due_at' => $milestone->due_at?->toIso8601String(), 'done_at' => $milestone->done_at?->toIso8601String(), 'by' => $by, 'role' => $role], $user);
        $this->outbox->record('sale', $sale->id, 'sale.milestone', ['listing_id' => $sale->listing_id, 'key' => $key, 'done' => $milestone->done_at !== null], $sale->agency_id);

        return $milestone;
    }
}
