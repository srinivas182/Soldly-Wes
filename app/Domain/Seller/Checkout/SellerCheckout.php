<?php

namespace App\Domain\Seller\Checkout;

use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Invoices\Issuer;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\OrderItem;
use App\Domain\Billing\Promo\PromoCode;
use App\Domain\Billing\Promo\PromoCodes;
use App\Domain\Compliance\Contracts\ContractBundles;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Seller\PrivateSelling;
use App\Domain\Sre\SreCosts;
use App\Domain\Sre\SreDiscounts;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Builds a seller's order for a listing: a package (or an upgrade, paying only the difference),
 * any add-ons not already bought, and a promo code. Amounts charged include GST (added to Soldly's own packages, Sprint 38.6) and there are no
 * surcharges. Orders on an agency storefront are paid to the agency's own Stripe account.
 */
class SellerCheckout
{
    /** Afterpay in Australia takes orders from $1 to $2,000. */
    private const AFTERPAY_MIN = 100;

    private const AFTERPAY_MAX = 200000;

    public function __construct(private readonly PromoCodes $promoCodes, private readonly SreDiscounts $sre) {}

    /** Sale packages for a sale, landlord packages for a rental (Sprint 30.8). */
    public function audienceFor(Listing $listing): string
    {
        return $listing->listing_type === ListingType::Rental ? 'rental' : 'sale';
    }

    /** The storefront whose packages apply to this listing: its agency's, or SoldSolo's own. */
    public function storefrontFor(Listing $listing): Storefront
    {
        $storefront = $listing->agency_id !== null
            ? Storefront::query()->where('agency_id', $listing->agency_id)->first()
            : Storefront::query()->where('is_house', true)->first();

        if ($storefront === null) {
            throw ValidationException::withMessages(['package' => 'Packages are not available for this listing yet.']);
        }

        return $storefront;
    }

    /**
     * Add-on slugs already paid for on this listing.
     *
     * @return list<string>
     */
    public function boughtAddons(Listing $listing): array
    {
        return array_values(OrderItem::query()
            ->where('is_addon', true)
            ->whereHas('order', fn ($q) => $q->where('listing_id', $listing->id)->whereIn('status', [OrderStatus::Paid, OrderStatus::Free, OrderStatus::PartlyRefunded]))
            ->with('package')
            ->get()
            ->map(fn (OrderItem $item) => $item->package?->slug)
            ->filter()
            ->unique()
            ->all());
    }

    /**
     * Price a choice without saving anything.
     *
     * @param  list<string>  $addonSlugs
     * @return array{storefront: Storefront, lines: list<array{0: string, 1: int, 2: SellerPackage, 3: bool}>, subtotal: int, discount: int, total: int, promo: PromoCode|null, member_discount: int}
     *
     * @throws ValidationException
     */
    public function quote(Listing $listing, ?string $packageSlug, array $addonSlugs, ?string $promoCode): array
    {
        $storefront = $this->storefrontFor($listing);
        $catalog = $storefront->sellerPackages()->active()->get()->keyBy('slug');
        $current = $listing->seller_package_id !== null ? SellerPackage::query()->find($listing->seller_package_id) : null;

        $lines = []; // [description, unit cents, package, is add-on]
        if ($packageSlug !== null && $packageSlug !== $current?->slug) {
            if (! $storefront->offersPrivateSelling()) { // Sprint 69.4: only Soldly sells private-sale packages
                throw ValidationException::withMessages(['package' => "{$storefront->name} doesn't sell private-sale packages. Packages are sold by ".Brand::name().'.']);
            }
            $package = $catalog->get($packageSlug);
            if ($package === null || $package->is_addon || $package->audience !== $this->audienceFor($listing)) {
                throw ValidationException::withMessages(['package' => 'Please choose one of the packages shown.']);
            }
            if ($current !== null && $package->price_cents <= $current->price_cents) {
                throw ValidationException::withMessages(['package' => "You are already on {$current->name}. You can move to a bigger package at any time."]);
            }
            // Soldly's own packages add GST on top (Sprint 38.6); an agency's are as the agency set them.
            $lines[] = $current === null
                ? [$package->name.' package', $package->chargeCents(), $package, false]
                : ["Upgrade from {$current->name} to {$package->name}", $package->chargeCents() - $current->chargeCents(), $package, false];
        } elseif ($current === null && $addonSlugs !== []) {
            throw ValidationException::withMessages(['package' => 'Please choose a package first.']);
        }

        $bought = $this->boughtAddons($listing);
        foreach (array_unique($addonSlugs) as $slug) {
            $addon = $catalog->get($slug);
            if ($addon === null || ! $addon->is_addon) {
                throw ValidationException::withMessages(['addons' => 'One of the add-ons is no longer available.']);
            }
            if (in_array($slug, $bought, true)) {
                throw ValidationException::withMessages(['addons' => "You already have {$addon->name}."]);
            }
            if ($slug === ContractBundles::SLUG) {
                // The contract bundle (Sprint 17.1): priced by state, and only once the partner is set up.
                $contracts = app(ContractBundles::class);
                if (! $contracts->available($listing)) {
                    throw ValidationException::withMessages(['addons' => 'The contract bundle is coming soon for your state.']);
                }
                $lines[] = [$addon->name.' ('.strtoupper((string) $listing->state).')', $contracts->price($listing), $addon, true];

                continue;
            }
            $lines[] = [$addon->name, $addon->chargeCents(), $addon, true];
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['package' => 'Choose a package or an add-on.']);
        }

        $subtotal = array_sum(array_column($lines, 1));
        $promo = null;
        $discount = 0;
        if ($promoCode !== null && trim($promoCode) !== '') {
            $slugs = array_map(fn (array $l) => $l[2]->slug, $lines);
            $promo = $this->promoCodes->find($storefront, $promoCode, $slugs);
            $discount = $this->promoCodes->discount($promo, array_combine($slugs, array_column($lines, 1)));
        }

        // socialrealestate.ai members: whichever saves more, the member price or the promo code (they don't add up).
        $member = $this->sre->sellerDiscount($storefront, $listing->seller_id, $subtotal);
        if ($member > $discount) {
            return ['storefront' => $storefront, 'lines' => $lines, 'subtotal' => $subtotal, 'discount' => $member, 'total' => $subtotal - $member, 'promo' => null, 'member_discount' => $member];
        }

        return ['storefront' => $storefront, 'lines' => $lines, 'subtotal' => $subtotal, 'discount' => $discount, 'total' => $subtotal - $discount, 'promo' => $promo, 'member_discount' => 0];
    }

    /**
     * @param  list<string>  $addonSlugs
     *
     * @throws ValidationException
     */
    public function createOrder(Listing $listing, User $seller, ?string $packageSlug, array $addonSlugs, ?string $promoCode): Order
    {
        ['storefront' => $storefront, 'lines' => $lines, 'subtotal' => $subtotal, 'discount' => $discount, 'total' => $total, 'promo' => $promo, 'member_discount' => $member]
            = $this->quote($listing, $packageSlug, $addonSlugs, $promoCode);

        // Sprint 52.1: Soldly sells to agencies only, so HQ takes no new seller orders.
        if ($storefront->is_house && ! app(PrivateSelling::class)->open()) {
            throw ValidationException::withMessages(['package' => Brand::name().' no longer sells packages to home owners. A local agency on '.Brand::name().' can sell your home privately for a fixed fee.']);
        }

        $account = $storefront->is_house ? null : $storefront->paymentAccount;
        if ($total > 0 && ! $storefront->is_house && $account?->canTakePayments() !== true) {
            throw ValidationException::withMessages(['package' => "{$storefront->name} is not taking card payments yet. Please contact them."]);
        }

        $issuer = Issuer::for($storefront->is_house ? null : $storefront->agency);

        return DB::transaction(function () use ($storefront, $listing, $seller, $lines, $subtotal, $discount, $total, $promo, $member, $account, $issuer): Order {
            $order = Order::query()->create([
                'kind' => OrderKind::SellerPackage,
                'storefront_id' => $storefront->id,
                'agency_id' => $storefront->is_house ? null : $storefront->agency_id,
                'user_id' => $seller->id,
                'listing_id' => $listing->id,
                'promo_code_id' => $promo?->id,
                'buyer_name' => $seller->name,
                'buyer_email' => $seller->email,
                'subtotal_cents' => $subtotal,
                'discount_cents' => $discount,
                'member_discount_cents' => $member,
                'total_cents' => $total,
                'gst_cents' => Gst::includedIn($total, $issuer->gstRegistered),
                'stripe_account' => $total > 0 ? $account?->stripe_account_id : null,
            ]);

            foreach ($lines as [$description, $cents, $package, $isAddon]) {
                // The SRE part of a Soldly package is its own line (Sprint 31.4).
                foreach ($isAddon ? [['description' => $description, 'cents' => $cents, 'kind' => null]] : app(SreCosts::class)->lines($package, $description, $cents) as $line) {
                    $order->items()->create([
                        'seller_package_id' => $package->id,
                        'description' => $line['description'],
                        'quantity' => 1,
                        'unit_price_cents' => $line['cents'],
                        'total_cents' => $line['cents'],
                        'is_addon' => $isAddon,
                        'kind' => $line['kind'],
                    ]);
                }
            }

            return $order;
        });
    }

    /**
     * Card always. Afterpay when it is switched on and the total is within its limits: Afterpay
     * treats services as a restricted category that each Stripe account needs approval for.
     *
     * @return list<string>
     */
    public function methods(Order $order): array
    {
        return (bool) config('soldly.payments.afterpay')
            && $order->total_cents >= self::AFTERPAY_MIN && $order->total_cents <= self::AFTERPAY_MAX
            ? ['card', 'afterpay_clearpay']
            : ['card'];
    }
}
