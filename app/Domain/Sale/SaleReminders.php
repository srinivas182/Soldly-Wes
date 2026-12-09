<?php

namespace App\Domain\Sale;

use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Models\SaleMilestone;
use App\Domain\Sale\Models\SaleParty;
use App\Domain\Sale\Notifications\SaleStepDue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Deadlines on the way to settlement: an email to the seller or agent and both conveyancers two
 * days before a step is due, and actions on the dashboards when a step is due soon or has passed.
 */
class SaleReminders
{
    /** Send reminders for steps due in the next two days. Returns how many steps were reminded. */
    public function send(): int
    {
        $count = 0;
        SaleMilestone::query()->with('sale.listing')->whereNull('done_at')->whereNull('reminded_at')
            ->whereBetween('due_at', [now(), now()->addHours(48)])
            ->whereHas('sale', fn ($q) => $q->whereIn('status', ['open', 'unconditional']))
            ->each(function (SaleMilestone $m) use (&$count): void {
                $label = Sales::steps($m->sale)[$m->key] ?? $m->key;
                $listing = $m->sale->listing;
                $area = $listing->seller_id !== null ? 'seller' : 'agency';
                Notification::send(app(ListingEnquiries::class)->recipients($listing), new SaleStepDue($m, $label, url("/{$area}/listings/{$listing->public_id}/legal")));
                foreach (SaleParty::query()->where('sale_id', $m->sale_id)->whereNull('revoked_at')->get() as $party) {
                    Notification::route('mail', $party->email)->notify(new SaleStepDue($m, $label, $party->url()));
                }
                $m->forceFill(['reminded_at' => now()])->save();
                $count++;
            });

        return $count;
    }

    /**
     * Dashboard actions for the listings someone looks after.
     *
     * @param  Collection<int, int>  $listingIds
     * @return list<array{key: string, tone: string, title: string, detail: string|null, href: string, label: string}>
     */
    public function actions(string $area, Collection $listingIds): array
    {
        $actions = [];
        $sales = Sale::query()->with(['listing', 'milestones', 'version'])->whereIn('listing_id', $listingIds)->whereIn('status', ['open', 'unconditional'])->orderBy('id')->get();
        foreach ($sales as $sale) {
            $steps = Sales::steps($sale);
            /** @var Listing $listing */
            $listing = $sale->listing;
            $href = "/{$area}/listings/{$listing->public_id}/legal";
            $zone = (string) (config('sale.timezones.'.$sale->state) ?? 'Australia/Sydney');
            foreach ($sale->milestones as $m) {
                if ($m->done_at !== null || $m->due_at === null || ! isset($steps[$m->key])) {
                    continue;
                }
                $label = $steps[$m->key];
                $when = $m->due_at->copy()->setTimezone($zone)->format('D j M, g:ia');
                if ($m->due_at->isPast()) {
                    $actions[] = ['key' => "sale-{$sale->id}-{$m->key}", 'tone' => 'red',
                        'title' => in_array($m->key, ['finance_approved', 'building_pest', 'sale_of_home', 'other_condition'], true)
                            ? "{$label}: the date passed without it. Ask the buyer's conveyancer, or get advice before ending the contract."
                            : "{$label}: was due {$when}",
                        'detail' => $listing->displayAddress(), 'href' => $href, 'label' => 'See the steps'];
                } elseif ($m->due_at->lte(now()->addHours(48))) {
                    $actions[] = ['key' => "sale-{$sale->id}-{$m->key}", 'tone' => 'orange', 'title' => "{$label}: due {$when}", 'detail' => $listing->displayAddress(), 'href' => $href, 'label' => 'See the steps'];
                }
            }
            // The clearance certificate: 15% is kept back without it.
            $clearance = $sale->milestones->firstWhere('key', 'clearance_certificate');
            if ($clearance !== null && $clearance->done_at === null && $sale->settlement_due_on !== null && $sale->settlement_due_on->lte(now()->addDays(14))
                && ! collect($actions)->contains('key', "sale-{$sale->id}-clearance_certificate")) {
                $actions[] = ['key' => "sale-{$sale->id}-clearance_certificate", 'tone' => 'red', 'title' => 'Give the buyer your ATO clearance certificate before settlement, or 15% of the price is kept back',
                    'detail' => $listing->displayAddress(), 'href' => $href, 'label' => 'See the steps'];
            }
        }

        return $actions;
    }
}
