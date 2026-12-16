<?php

namespace App\Domain\Sre;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Syndication\Connectors\PortalUnavailable;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * SRE packages ordered from a listing (Sprint 31.2), with a default package per agency used for new
 * listings. SRE invoices the agent directly; Soldly only places the order and shows it. Until SRE's
 * API is ready, a stand-in with the agreed shape is used in tests and demo; on the live site the
 * picker stays hidden until the admin switches it on.
 */
class SrePackages
{
    /** The stand-in catalogue (driver 'stub'), shaped like SRE's API. */
    public const STUB = [
        ['id' => 'sre-flex', 'name' => 'FlexSale', 'price_cents' => 19900, 'summary' => 'Listed on socialrealestate.ai until sold, with social posts.'],
        ['id' => 'sre-boost', 'name' => 'FlexSale Boost', 'price_cents' => 39900, 'summary' => 'FlexSale plus paid social reach for 30 days.'],
        ['id' => 'sre-premium', 'name' => 'FlexSale Premium', 'price_cents' => 69900, 'summary' => 'Boost plus video and top placement for 30 days.'],
    ];

    public function __construct(
        private readonly SreClient $client,
        private readonly Settings $settings,
        private readonly AuditLogger $audit,
    ) {}

    private function stub(): bool
    {
        return config('sre.packages_driver') === 'stub';
    }

    public function enabled(): bool
    {
        return $this->stub() || ((bool) $this->settings->get('sre.packages_enabled', false) && $this->client->configured());
    }

    /**
     * @return list<array{id: string, name: string, price_cents: int, summary: string}>
     */
    public function catalog(): array
    {
        if (! $this->enabled()) {
            return [];
        }
        if ($this->stub()) {
            return self::STUB;
        }

        /** @var list<array{id: string, name: string, price_cents: int, summary: string}> */
        return Cache::remember('sre:packages', now()->addHour(), function (): array {
            try {
                return $this->client->packages();
            } catch (PortalUnavailable) {
                return [];
            }
        });
    }

    /**
     * What the listing studio shows for an agency listing; null when SRE packages aren't on.
     *
     * @return array{packages: list<array{id: string, name: string, price_cents: int, summary: string}>, orders: list<array{id: int, name: string, price_cents: int, status: string, at: string|null}>, default: string|null, feed: bool}|null
     */
    public function forListing(Listing $listing): ?array
    {
        if ($listing->agency_id === null || ! $this->enabled()) {
            return null;
        }

        return [
            'packages' => $this->catalog(),
            'orders' => array_values(SreOrder::query()->where('listing_id', $listing->id)->latest('id')->get()->map(fn (SreOrder $o) => $o->toRow())->all()),
            'default' => Agency::query()->whereKey($listing->agency_id)->value('sre_default_package'),
            'feed' => SreFeed::wants($listing),
        ];
    }

    /**
     * @throws ValidationException
     */
    public function order(Listing $listing, string $packageId, User $by): SreOrder
    {
        $package = collect($this->catalog())->firstWhere('id', $packageId);
        if ($package === null || $listing->agency_id === null) {
            throw ValidationException::withMessages(['package' => 'Please choose one of the SRE packages shown.']);
        }
        if (SreOrder::query()->where('listing_id', $listing->id)->where('package_id', $packageId)->whereIn('status', ['ordered', 'active', 'awaiting_payment', 'paid'])->exists()) {
            throw ValidationException::withMessages(['package' => "This listing already has {$package['name']}."]);
        }

        // Sprint 48.2: with SRE paid through Stripe, the package is charged first and sent once paid.
        if (app(SreStripe::class)->enabled()) {
            $order = SreOrder::query()->create([
                'listing_id' => $listing->id, 'agency_id' => $listing->agency_id, 'user_id' => $by->id, 'package_id' => $packageId,
                'name' => $package['name'], 'price_cents' => $package['price_cents'], 'status' => 'awaiting_payment',
            ]);
            app(SreBilling::class)->charge($order, $listing, $by);

            return $order->refresh();
        }

        $order = SreOrder::query()->create([
            'listing_id' => $listing->id, 'agency_id' => $listing->agency_id, 'user_id' => $by->id, 'package_id' => $packageId,
            'name' => $package['name'], 'price_cents' => $package['price_cents'], 'status' => 'awaiting_payment',
        ]);
        try {
            $this->send($order, throw: true);
        } catch (ValidationException $e) {
            $order->delete();

            throw $e;
        }
        $this->audit->log('sre.package_ordered', $listing, [], ['package' => $packageId, 'order' => $order->external_id], $by);

        return $order;
    }

    /**
     * Place the order with SRE. Paid orders that SRE can't take right now stay "paid" and are sent
     * again by soldly:sre:payments (Sprint 48.2).
     */
    public function send(SreOrder $order, bool $throw = false): SreOrder
    {
        $listing = $order->listing;
        $by = $order->user_id !== null ? User::query()->find($order->user_id) : null;
        try {
            $placed = $this->stub()
                ? ['id' => 'stub-'.Str::lower((string) Str::ulid()), 'status' => 'ordered']
                : $this->client->order([
                    'listing_id' => (string) $listing?->public_id,
                    'package_id' => $order->package_id,
                    'agent_email' => (string) $by?->email,
                    'agency' => (string) Agency::query()->whereKey($order->agency_id)->value('name'),
                ]);
        } catch (PortalUnavailable $e) {
            if ($throw) {
                throw ValidationException::withMessages(['package' => $e->getMessage()]);
            }
            $order->forceFill(['status' => 'paid'])->save();

            return $order;
        }
        $order->forceFill(['status' => $placed['status'] === 'active' ? 'active' : 'ordered', 'external_id' => $placed['id']])->save();

        return $order;
    }

    /** The agency's default SRE package for new listings; null for none. */
    public function setDefault(Agency $agency, ?string $packageId, User $by): void
    {
        if ($packageId !== null && collect($this->catalog())->firstWhere('id', $packageId) === null) {
            throw ValidationException::withMessages(['package' => 'Please choose one of the SRE packages shown.']);
        }
        $agency->forceFill(['sre_default_package' => $packageId])->save();
        $this->audit->log('sre.default_package', $agency, [], ['package' => $packageId], $by);
    }

    /** A new listing sent to SRE gets the agency's default package, ordered for its lead agent. */
    public function orderDefault(Listing $listing): ?SreOrder
    {
        if ($listing->agency_id === null || ! $this->enabled() || SreOrder::query()->where('listing_id', $listing->id)->exists()) {
            return null;
        }
        $default = Agency::query()->whereKey($listing->agency_id)->value('sre_default_package');
        $agent = $listing->lead_agent_id !== null ? User::query()->find($listing->lead_agent_id) : null;
        if (! is_string($default) || $agent === null) {
            return null;
        }
        try {
            return $this->order($listing, $default, $agent);
        } catch (ValidationException) {
            return null; // the default was withdrawn by SRE; the agent can pick one on the listing
        }
    }
}
