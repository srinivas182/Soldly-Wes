<?php

namespace App\Domain\Syndication\Launches;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Settings\Settings;
use App\Support\Brand;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The launch fee for listings sent through Soldly's portal accounts (Sprint 31.1). It is charged
 * once per listing, for realestate.com.au and Domain together, when the listing first goes live
 * there. A listing a portal refuses never goes live, so it is never charged. Plans can include
 * free launches each month; the fee goes on the agency's next Stripe invoice.
 */
class PortalLaunches
{
    public const DEFAULT_FEE_CENTS = 9900;

    public function __construct(private readonly Settings $settings, private readonly StripeClient $stripe) {}

    public function feeCents(): int
    {
        return max(0, (int) $this->settings->get('portals.launch_fee_cents', self::DEFAULT_FEE_CENTS));
    }

    public static function period(): string
    {
        return now('Australia/Sydney')->format('Y-m');
    }

    public function freeAllowance(Agency $agency): int
    {
        return (int) (AgencySubscription::query()->where('agency_id', $agency->id)->with('plan')->first()?->plan->free_launches ?? 0);
    }

    /** Free launches left this month. */
    public function freeLeft(Agency $agency): int
    {
        $used = PortalLaunch::query()->where('agency_id', $agency->id)->where('period', self::period())->where('status', PortalLaunch::FREE)->where('amount_cents', 0)->count();

        return max(0, $this->freeAllowance($agency) - $used);
    }

    /** The listing went live through Soldly's account: record its launch once, and bill it. */
    public function wentLive(int $listingId, ?int $portalId): ?PortalLaunch
    {
        $listing = Listing::acrossAgencies()->find($listingId);
        if ($listing === null || $listing->agency_id === null) {
            return null; // private sales are covered by their package
        }
        $agency = Agency::query()->find($listing->agency_id);
        if ($agency === null || PortalLaunch::query()->where('listing_id', $listing->id)->exists()) {
            return null;
        }

        try {
            $launch = DB::transaction(function () use ($listing, $agency, $portalId): PortalLaunch {
                Agency::query()->whereKey($agency->id)->lockForUpdate()->first(); // one free-launch count at a time
                $fee = Gst::add($this->feeCents()); // the fee is set before GST (Sprint 38.5)
                $free = $fee === 0 || $this->freeLeft($agency) > 0;

                return PortalLaunch::query()->create([
                    'listing_id' => $listing->id,
                    'agency_id' => $agency->id,
                    'portal_id' => $portalId,
                    'status' => $free ? PortalLaunch::FREE : PortalLaunch::DUE,
                    'amount_cents' => $free ? 0 : $fee,
                    'period' => self::period(),
                ]);
            });
        } catch (QueryException) {
            return null; // launched by another worker at the same moment
        }

        if ($launch->status === PortalLaunch::DUE) {
            $this->bill($launch, $agency, $listing);
        }

        return $launch;
    }

    /** Adds a due launch to the agency's next Stripe invoice. Without a card on file it waits. */
    public function bill(PortalLaunch $launch, Agency $agency, ?Listing $listing = null): bool
    {
        if ($launch->status !== PortalLaunch::DUE || $agency->stripe_customer_id === null || ! $this->stripe->configured()) {
            return false;
        }
        $listing ??= Listing::acrossAgencies()->find($launch->listing_id);
        try {
            $item = $this->stripe->post('/v1/invoiceitems', [
                'customer' => $agency->stripe_customer_id,
                'amount' => $launch->amount_cents,
                'currency' => 'aud',
                'description' => ('Portal launch through '.Brand::name().': ').($listing?->displayAddress() ?? 'listing '.$launch->listing_id),
            ], idempotencyKey: 'soldly-launch-'.$launch->listing_id);
        } catch (Throwable $e) {
            Log::warning('Portal launch fee not billed yet', ['launch' => $launch->id, 'error' => $e->getMessage()]);

            return false;
        }
        $launch->forceFill(['status' => PortalLaunch::CHARGED, 'stripe_invoice_item' => (string) ($item['id'] ?? '')])->save();

        return true;
    }

    /** Bills launches still waiting for a card on file (daily). */
    public function billDue(): int
    {
        $billed = 0;
        PortalLaunch::query()->where('status', PortalLaunch::DUE)->orderBy('id')->each(function (PortalLaunch $launch) use (&$billed): void {
            $agency = Agency::query()->find($launch->agency_id);
            if ($agency !== null && $this->bill($launch, $agency)) {
                $billed++;
            }
        });

        return $billed;
    }

    /**
     * What the agency sees on its Portals page.
     *
     * @return array{fee_cents: int, free_left: int, launches: list<array{address: string, status: string, amount_cents: int, at: string|null}>}
     */
    public function summary(Agency $agency): array
    {
        return [
            'fee_cents' => $this->feeCents(),
            'free_left' => $this->freeLeft($agency),
            'launches' => array_values(PortalLaunch::query()->where('agency_id', $agency->id)->with('listing')->latest('id')->limit(20)->get()
                ->map(fn (PortalLaunch $l) => [
                    'address' => $l->listing?->displayAddress() ?? 'Removed listing',
                    'status' => $l->status,
                    'amount_cents' => $l->amount_cents,
                    'at' => $l->created_at?->toIso8601String(),
                ])->all()),
        ];
    }
}
