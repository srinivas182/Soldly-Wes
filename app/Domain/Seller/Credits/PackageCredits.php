<?php

namespace App\Domain\Seller\Credits;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Invoices\Issuer;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\Refund;
use App\Domain\Billing\Promo\PromoCodes;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\PlaceQuery;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Seller\Credits\Notifications\PackageGiveAnswered;
use App\Domain\Seller\Credits\Notifications\PackageGiven;
use App\Domain\Seller\SellerStart;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Sre\SreCosts;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Packages bought for a named property (Sprint 30.3).
 *
 * A seller buys one of Soldly's packages for an address, then lists the property with it, or gives
 * it to any agent on Soldly: the agent accepts and lists it for the seller, already paid. An agent
 * can also buy a package upfront for a property. A credit is used once, for its address only;
 * it is refundable until used (through the usual order refund) and lapses after 12 months.
 */
class PackageCredits
{
    public const VALID_MONTHS = 12;

    public const OFFER_DAYS = 7;

    public function __construct(
        private readonly PromoCodes $promoCodes,
        private readonly SellerStart $start,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Soldly's packages that can be bought for a property: its paid packages, not add-ons.
     *
     * @return Collection<int, SellerPackage>
     */
    public function catalog(): Collection
    {
        return SellerPackage::query()->whereNull('storefront_id')->where('is_addon', false)->active()->where('price_cents', '>', 0)->ordered()->get();
    }

    public function house(): Storefront
    {
        $house = Storefront::query()->where('is_house', true)->first();
        if ($house === null) {
            throw ValidationException::withMessages(['package' => 'Packages are not on sale yet. Please try again later.']);
        }

        return $house;
    }

    /**
     * The order for a package bought for an address, and its credit waiting for payment.
     *
     * @param  array{street_address: string, place: string}  $address
     *
     * @throws ValidationException
     */
    public function buy(User $buyer, string $slug, array $address, ?string $promoCode = null, ?Agency $forAgency = null): Order
    {
        $package = $this->catalog()->firstWhere('slug', $slug);
        if ($package === null) {
            throw ValidationException::withMessages(['package' => 'Please choose one of the packages shown.']);
        }
        $suburb = $this->suburb($address['place']);
        if ($suburb === null) {
            throw ValidationException::withMessages(['place' => 'Pick the suburb from the list as you type.']);
        }
        $street = trim($address['street_address']);
        if ($street === '') {
            throw ValidationException::withMessages(['street_address' => 'Enter the street address.']);
        }
        if ($forAgency !== null && ! $this->isAgentOf($buyer, $forAgency->id)) {
            throw ValidationException::withMessages(['package' => 'Only agents of the agency can buy for it.']);
        }
        if ($forAgency !== null && $package->forRental()) { // Sprint 30.8: landlord packages are for landlords
            throw ValidationException::withMessages(['package' => 'Landlord packages are for private landlords. Agencies list rentals from Listing Studio.']);
        }

        $house = $this->house();
        $price = $package->chargeCents(); // plus GST on Soldly's own packages (Sprint 38.6)
        $promo = null;
        $discount = 0;
        if ($promoCode !== null && trim($promoCode) !== '') {
            $promo = $this->promoCodes->find($house, $promoCode, [$package->slug]);
            $discount = $this->promoCodes->discount($promo, [$package->slug => $price]);
        }
        $total = $price - $discount;
        $issuer = Issuer::for(null);

        return DB::transaction(function () use ($buyer, $package, $suburb, $street, $forAgency, $house, $price, $promo, $discount, $total, $issuer): Order {
            $order = Order::query()->create([
                'kind' => OrderKind::SellerPackage,
                'storefront_id' => $house->id,
                'agency_id' => null,
                'user_id' => $buyer->id,
                'listing_id' => null,
                'promo_code_id' => $promo?->id,
                'buyer_name' => $forAgency !== null ? ($forAgency->legal_name ?? $forAgency->name) : $buyer->name,
                'buyer_email' => $buyer->email,
                'buyer_abn' => $forAgency?->abn,
                'subtotal_cents' => $price,
                'discount_cents' => $discount,
                'member_discount_cents' => 0,
                'total_cents' => $total,
                'gst_cents' => Gst::includedIn($total, $issuer->gstRegistered),
                'stripe_account' => null,
            ]);
            // The SRE part of a Soldly package is its own line (Sprint 31.4).
            foreach (app(SreCosts::class)->lines($package, "{$package->name} package for ".Str::limit("{$street}, {$suburb->name}", 120), $price) as $line) {
                $order->items()->create([
                    'seller_package_id' => $package->id,
                    'description' => $line['description'],
                    'quantity' => 1,
                    'unit_price_cents' => $line['cents'],
                    'total_cents' => $line['cents'],
                    'is_addon' => false,
                    'kind' => $line['kind'],
                ]);
            }

            $credit = PackageCredit::query()->create([
                'seller_package_id' => $package->id,
                'order_id' => $order->id,
                'buyer_id' => $buyer->id,
                'agency_id' => $forAgency?->id,
                'street_address' => $street,
                'suburb_id' => $suburb->id,
                'suburb_name' => $suburb->name,
                'state' => $suburb->state,
                'postcode' => $suburb->postcode,
                'latitude' => $suburb->latitude !== null ? (float) $suburb->latitude : null,
                'longitude' => $suburb->longitude !== null ? (float) $suburb->longitude : null,
                'price_cents' => $package->price_cents,
                'includes_sre' => $package->includes_sre,
                'status' => PackageCredit::PENDING,
            ]);
            $this->audit->log('package_credit.ordered', $credit, [], ['package' => $package->slug, 'order' => $order->public_id], $buyer);

            return $order;
        });
    }

    /** The order was paid: the credit can be used (OrderPaid listener). */
    public function paid(Order $order): void
    {
        $credit = PackageCredit::query()->where('order_id', $order->id)->where('status', PackageCredit::PENDING)->first();
        if ($credit === null) {
            return;
        }
        $credit->forceFill(['status' => PackageCredit::AVAILABLE, 'expires_at' => now()->addMonths(self::VALID_MONTHS)])->save();
        $this->audit->log('package_credit.paid', $credit, [], ['order' => $order->public_id]);
    }

    /** The order was refunded in full: an unused credit can no longer be used (OrderRefunded listener). */
    public function refunded(Refund $refund): void
    {
        $order = $refund->order;
        if ($order->refundableCents() > 0) {
            return; // a part refund (for example, a goodwill credit) keeps the package
        }
        $credit = PackageCredit::query()->where('order_id', $order->id)->whereIn('status', [PackageCredit::PENDING, PackageCredit::AVAILABLE, PackageCredit::OFFERED])->first();
        if ($credit !== null) {
            $credit->forceFill(['status' => PackageCredit::REFUNDED])->save();
            $this->audit->log('package_credit.refunded', $credit, [], ['order' => $order->public_id]);
        }
    }

    /**
     * Credits a person bought, and credits offered to them as an agent.
     *
     * @return array{mine: Collection<int, PackageCredit>, offered: Collection<int, PackageCredit>}
     */
    public function forUser(User $user): array
    {
        return [
            'mine' => PackageCredit::query()->where('buyer_id', $user->id)->where('status', '!=', PackageCredit::PENDING)
                ->with(['package', 'offeredUser:id,name', 'offeredAgency:id,name', 'listing'])->latest('id')->get(),
            'offered' => PackageCredit::query()->where('offered_user_id', $user->id)->where('status', PackageCredit::OFFERED)
                ->with(['package', 'buyer:id,name', 'offeredAgency:id,name'])->latest('offered_at')->get(),
        ];
    }

    /**
     * List the property with the credit: a draft listing with the package already paid. A seller's
     * own listing has no agency; an agent's upfront credit lists under their agency, led by them.
     *
     * @throws ValidationException
     */
    public function use(PackageCredit $credit, User $user): Listing
    {
        return $this->locked($credit, function (PackageCredit $credit) use ($user): Listing {
            $this->assertHolder($credit, $user);
            if ($credit->status !== PackageCredit::AVAILABLE) {
                throw ValidationException::withMessages(['credit' => $this->unavailable($credit)]);
            }

            $listing = $credit->boughtByAgent()
                ? $this->draft($credit, sellerId: null, agencyId: $credit->agency_id, leadAgentId: $user->id)
                : $this->draft($credit, sellerId: $user->id, agencyId: null, leadAgentId: null);
            $this->markUsed($credit, $listing, $user);

            return $listing;
        });
    }

    /**
     * Offer the credit to an agent from the directory; it waits for them to accept.
     *
     * @throws ValidationException
     */
    public function give(PackageCredit $credit, User $seller, AgentProfile $profile): PackageCredit
    {
        return $this->locked($credit, function (PackageCredit $credit) use ($seller, $profile): PackageCredit {
            $this->assertHolder($credit, $seller);
            if ($credit->boughtByAgent()) {
                throw ValidationException::withMessages(['credit' => 'Packages bought by an agent stay with their agency.']);
            }
            if ($credit->package->forRental()) {
                throw ValidationException::withMessages(['credit' => 'A landlord package is for listing your own rental, so it cannot be given to an agent.']);
            }
            if ($credit->status !== PackageCredit::AVAILABLE) {
                throw ValidationException::withMessages(['credit' => $this->unavailable($credit)]);
            }
            if (! $this->isAgentOf($profile->user, $profile->agency_id)) {
                throw ValidationException::withMessages(['agent' => 'That agent is no longer with their agency. Please pick another.']);
            }

            $credit->forceFill([
                'status' => PackageCredit::OFFERED,
                'offered_profile_id' => $profile->id,
                'offered_user_id' => $profile->user_id,
                'offered_agency_id' => $profile->agency_id,
                'offered_at' => now(),
                'offer_expires_at' => now()->addDays(self::OFFER_DAYS),
            ])->save();
            $this->audit->log('package_credit.given', $credit, [], ['agent' => $profile->user_id, 'agency' => $profile->agency_id], $seller);
            $profile->user?->notify(new PackageGiven($credit));

            return $credit;
        });
    }

    /** The seller takes back a credit the agent hasn't answered yet. */
    public function takeBack(PackageCredit $credit, User $seller): PackageCredit
    {
        return $this->locked($credit, function (PackageCredit $credit) use ($seller): PackageCredit {
            $this->assertHolder($credit, $seller);
            if ($credit->status !== PackageCredit::OFFERED) {
                throw ValidationException::withMessages(['credit' => 'This package is not waiting for an agent.']);
            }
            $this->clearOffer($credit);
            $this->audit->log('package_credit.taken_back', $credit, [], [], $seller);

            return $credit;
        });
    }

    /**
     * The agent accepts: the property is listed under their agency, led by them, for the seller,
     * with the package already paid.
     *
     * @throws ValidationException
     */
    public function accept(PackageCredit $credit, User $agent): Listing
    {
        return $this->locked($credit, function (PackageCredit $credit) use ($agent): Listing {
            $this->assertOfferedTo($credit, $agent);
            if (! $this->isAgentOf($agent, (int) $credit->offered_agency_id)) {
                throw ValidationException::withMessages(['credit' => 'You are no longer with the agency this package was given to.']);
            }

            $listing = $this->draft($credit, sellerId: $credit->buyer_id, agencyId: (int) $credit->offered_agency_id, leadAgentId: $agent->id);
            $this->markUsed($credit, $listing, $agent);
            $credit->buyer->notify(new PackageGiveAnswered($credit, 'accepted'));

            return $listing;
        });
    }

    /** The agent declines: the seller has the credit back. */
    public function decline(PackageCredit $credit, User $agent): PackageCredit
    {
        return $this->locked($credit, function (PackageCredit $credit) use ($agent): PackageCredit {
            $this->assertOfferedTo($credit, $agent);
            $name = (string) $agent->name;
            $this->clearOffer($credit);
            $this->audit->log('package_credit.declined', $credit, [], [], $agent);
            $credit->buyer->notify(new PackageGiveAnswered($credit, 'declined', $name));

            return $credit;
        });
    }

    /**
     * Every 15 minutes: offers nobody answered go back to the seller after 7 days; credits not used
     * within 12 months lapse.
     *
     * @return array{offers: int, expired: int}
     */
    public function tick(): array
    {
        $offers = 0;
        PackageCredit::query()->where('status', PackageCredit::OFFERED)->where('offer_expires_at', '<=', now())->with(['buyer', 'offeredUser'])->get()
            ->each(function (PackageCredit $credit) use (&$offers): void {
                $name = (string) $credit->offeredUser?->name;
                $this->clearOffer($credit);
                $credit->buyer->notify(new PackageGiveAnswered($credit, 'expired', $name));
                $offers++;
            });

        $expired = PackageCredit::query()->where('status', PackageCredit::AVAILABLE)->where('expires_at', '<=', now())
            ->update(['status' => PackageCredit::EXPIRED, 'updated_at' => now()]);

        return ['offers' => $offers, 'expired' => $expired];
    }

    /**
     * @template T
     *
     * @param  callable(PackageCredit): T  $work
     * @return T
     */
    private function locked(PackageCredit $credit, callable $work): mixed
    {
        return DB::transaction(function () use ($credit, $work) {
            $fresh = PackageCredit::query()->lockForUpdate()->findOrFail($credit->id);

            return $work($fresh);
        });
    }

    private function draft(PackageCredit $credit, ?int $sellerId, ?int $agencyId, ?int $leadAgentId): Listing
    {
        [$unit, $number, $street] = $this->start->splitStreet($credit->street_address);
        $listing = new Listing([
            'agency_id' => $agencyId,
            'seller_id' => $sellerId,
            // A landlord package starts a rental (Sprint 30.8); every other package a sale.
            'listing_type' => $credit->package->forRental() ? ListingType::Rental : ListingType::Sale,
            'category' => PropertyCategory::Residential,
            'property_type' => 'house',
            'unit_number' => $unit,
            'street_number' => $number,
            'street_name' => $street,
            'suburb_id' => $credit->suburb_id,
            'suburb_name' => $credit->suburb_name,
            'state' => $credit->state,
            'postcode' => $credit->postcode,
            'latitude' => $credit->latitude,
            'longitude' => $credit->longitude,
            'source' => 'soldly',
        ]);
        $listing->forceFill([
            'lead_agent_id' => $leadAgentId,
            'seller_package_id' => $credit->seller_package_id,
            'package_paid_at' => now(),
        ])->save();

        return $listing;
    }

    private function markUsed(PackageCredit $credit, Listing $listing, User $by): void
    {
        $credit->forceFill(['status' => PackageCredit::USED, 'listing_id' => $listing->id, 'used_at' => now()])->save();
        if ($credit->order_id !== null) {
            Order::query()->whereKey($credit->order_id)->whereNull('listing_id')->update(['listing_id' => $listing->id]);
        }
        $this->audit->log('package_credit.used', $credit, [], ['listing' => $listing->public_id], $by);
    }

    private function clearOffer(PackageCredit $credit): void
    {
        $credit->forceFill([
            'status' => PackageCredit::AVAILABLE,
            'offered_profile_id' => null,
            'offered_user_id' => null,
            'offered_agency_id' => null,
            'offered_at' => null,
            'offer_expires_at' => null,
        ])->save();
    }

    private function assertHolder(PackageCredit $credit, User $user): void
    {
        if ($credit->buyer_id !== $user->id) {
            abort(404);
        }
    }

    private function assertOfferedTo(PackageCredit $credit, User $agent): void
    {
        if ($credit->status !== PackageCredit::OFFERED || $credit->offered_user_id !== $agent->id) {
            throw ValidationException::withMessages(['credit' => 'This package is no longer waiting for you.']);
        }
    }

    private function unavailable(PackageCredit $credit): string
    {
        return match ($credit->status) {
            PackageCredit::USED => 'This package has already been used.',
            PackageCredit::OFFERED => 'This package is waiting for an agent. Take it back first.',
            PackageCredit::REFUNDED => 'This package was refunded.',
            PackageCredit::EXPIRED => 'This package has expired.',
            default => 'This package is waiting for payment.',
        };
    }

    private function isAgentOf(?User $user, int $agencyId): bool
    {
        return $user !== null && AgencyMembership::query()->where('agency_id', $agencyId)->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active->value)
            ->whereIn('role', [AgencyRole::Principal->value, AgencyRole::Agent->value])->exists();
    }

    private function suburb(string $text): ?Suburb
    {
        ['name' => $name, 'postcode' => $postcode] = PlaceQuery::parse($text);
        if ($name === '') {
            return null;
        }
        $query = Suburb::query()->whereRaw('lower(name) = ?', [Str::lower($name)]);
        if ($postcode !== null) {
            $query->where('postcode', $postcode);
        }

        return $query->orderBy('id')->first();
    }
}
