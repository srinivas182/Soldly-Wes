<?php

namespace App\Http\Controllers\Seller;

use App\Domain\Billing\Enums\InvoiceType;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\PayLater\PayLater;
use App\Domain\Billing\PayLater\PayLaterPartner;
use App\Domain\Billing\Payments;
use App\Domain\Compliance\Contracts\ContractBundles;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingChecks;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Seller\Checkout\SellerCheckout;
use App\Domain\Seller\SuccessFees\SuccessFees;
use App\Domain\Sre\SreDiscounts;
use App\Domain\Sre\SreMemberships;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Voice\Models\ListingPhoneLine;
use App\Domain\Voice\PrivateLines;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Leave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Sellers choose a package and add-ons for a listing, pay on Stripe Checkout, and come back to
 * a "what happens next" page. Receipts and tax invoices are listed in their dashboard.
 */
class CheckoutController extends Controller
{
    public function __construct(private readonly SellerCheckout $checkout, private readonly SreDiscounts $sre) {}

    /** Sprint 73.3: a private listing without a number of its own, and not bought yet. */
    private function canBuyOwnNumber(Listing $listing): bool
    {
        $lines = app(PrivateLines::class);

        return $lines->applies($listing) && ! $lines->ownNumberPaid($listing)
            && ! ListingPhoneLine::query()->where('listing_id', $listing->id)->where('mode', 'private')->where('kind', 'dedicated')->where('status', '!=', 'released')->exists();
    }

    private function hasPrivateNumber(Listing $listing): bool
    {
        return ListingPhoneLine::query()->where('listing_id', $listing->id)->where('mode', 'private')->where('status', '!=', 'released')->exists();
    }

    public function show(Request $request, string $listing): Response
    {
        $model = $this->listing($request, $listing);
        $storefront = $this->checkout->storefrontFor($model);
        $catalog = $storefront->sellerPackages()->active()->ordered()->get();
        // Sprint 71.11: more calls and texts only for a listing that has a private number.
        if (! $this->hasPrivateNumber($model)) {
            $catalog = $catalog->reject(fn (SellerPackage $a) => $a->slug === PrivateLines::TOP_UP)->values();
        }
        // Sprint 73.3: an own number only for a private listing that doesn't have one yet.
        if (! $this->canBuyOwnNumber($model)) {
            $catalog = $catalog->reject(fn (SellerPackage $a) => $a->slug === PrivateLines::OWN_NUMBER)->values();
        }
        $current = $model->seller_package_id !== null ? SellerPackage::query()->find($model->seller_package_id) : null;
        $account = $storefront->is_house ? null : $storefront->paymentAccount;

        return Inertia::render('areas/seller/package', [
            // The first package for a draft: paying sends a finished listing to approval (Sprint 26.2).
            'listing' => ['id' => $model->public_id, 'address' => $model->displayAddress(), 'first' => $model->seller_package_id === null && $model->status === ListingStatus::Draft],
            // No new packages once the agency switched private selling off; sellers already on one keep their add-ons (Sprint 30.2).
            'packages' => $storefront->offersPrivateSelling() ? $catalog->where('is_addon', false)->where('audience', $this->checkout->audienceFor($model))->map->toPublicArray()->values() : [],
            'addons' => $catalog->where('is_addon', true)->map(fn (SellerPackage $a) => $a->slug === ContractBundles::SLUG ? [ // priced by state (Sprint 17.1)
                ...$a->toPublicArray(), 'price_cents' => app(ContractBundles::class)->price($model), 'charge_cents' => app(ContractBundles::class)->price($model), 'plus_gst' => false, 'available' => app(ContractBundles::class)->available($model),
                'summary' => app(ContractBundles::class)->bundle($model)['label'] ?? $a->summary,
            ] : $a->toPublicArray())->values(),
            'current' => $current === null ? null : ['slug' => $current->slug, 'name' => $current->name, 'price_cents' => $current->price_cents, 'charge_cents' => $current->chargeCents()],
            'boughtAddons' => $this->checkout->boughtAddons($model),
            'seller' => $storefront->is_house ? null : $storefront->name,
            'canPay' => $storefront->is_house || $account?->canTakePayments() === true,
            'refundPolicy' => $storefront->refundPolicyText(),
            'cancelled' => $request->query('checkout') === 'cancelled',
            'member' => $this->memberOffer($storefront, $this->seller($request)),
            // Sprint 48.3: pay at settlement with a partner the storefront connected; the vendor chooses.
            'payLater' => app(PayLater::class)->available($storefront)->map(fn (PayLaterPartner $p) => ['partner' => $p->partner, 'name' => $p->name(), 'fee' => $p->fee_note])->values(),
        ]);
    }

    public function store(Request $request, string $listing, Payments $payments): HttpResponse
    {
        $model = $this->listing($request, $listing);
        $data = $request->validate([
            'package' => ['nullable', 'string', 'max:40'],
            'addons' => ['array', 'max:20'],
            'addons.*' => ['string', 'max:40'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'pay_with' => ['nullable', 'string', 'in:card,'.implode(',', array_keys(PayLater::PARTNERS))], // Sprint 48.3
            'success_fee_ok' => ['nullable', 'boolean'], // Sprint 15C.4
        ]);
        if (in_array(PrivateLines::TOP_UP, (array) ($data['addons'] ?? []), true) && ! $this->hasPrivateNumber($model)) {
            throw ValidationException::withMessages(['addons' => 'More calls and texts are for a listing with a private number.']);
        }
        if (in_array(PrivateLines::OWN_NUMBER, (array) ($data['addons'] ?? []), true) && ! $this->canBuyOwnNumber($model)) {
            throw ValidationException::withMessages(['addons' => 'This listing already has a number of its own.']);
        }
        // Sprint 15C.4: a package with a fee on sale needs the seller's clear yes before paying.
        $chosen = ($data['package'] ?? null) === null ? null
            : $this->checkout->storefrontFor($model)->ownPackages()->where('slug', $data['package'])->first();
        if ($chosen !== null && SuccessFees::describe($chosen) !== null && ! ($data['success_fee_ok'] ?? false)) {
            throw ValidationException::withMessages(['success_fee_ok' => 'Tick to agree to the success fee: '.SuccessFees::describe($chosen).'.']);
        }

        $order = $this->checkout->createOrder($model, $this->seller($request), $data['package'] ?? null, array_values($data['addons'] ?? []), $data['promo_code'] ?? null);
        if (($data['pay_with'] ?? 'card') !== 'card' && $order->total_cents > 0) {
            // Pay at settlement: the vendor applies on the partner's own form; the order waits for approval.
            return Leave::to(app(PayLater::class)->start($order, $this->checkout->storefrontFor($model), (string) $data['pay_with']));
        }

        $done = url('/seller/orders/'.$order->public_id);
        $url = $payments->checkout($order, $done, url('/seller/listings/'.$model->public_id.'/package?checkout=cancelled'), $this->checkout->methods($order));

        return $url === $done ? redirect($done) : Leave::to($url);
    }

    /**
     * The socialrealestate.ai member price on SoldSolo's own storefront: applied for members,
     * offered to everyone else.
     *
     * @return array{percent: int, member: bool, join_url: string}|null
     */
    private function memberOffer(Storefront $storefront, User $seller): ?array
    {
        $percent = $this->sre->sellerPercent();
        if (! $storefront->is_house || $percent === 0) {
            return null;
        }

        return ['percent' => $percent, 'member' => app(SreMemberships::class)->forUser($seller->id)?->isMember() === true, 'join_url' => '/seller/socialrealestate/join'];
    }

    /** Promo code check while the seller is still choosing. */
    public function quote(Request $request, string $listing): JsonResponse
    {
        $model = $this->listing($request, $listing);
        $data = $request->validate([
            'package' => ['nullable', 'string', 'max:40'],
            'addons' => ['array', 'max:20'],
            'addons.*' => ['string', 'max:40'],
            'promo_code' => ['required', 'string', 'max:40'],
        ]);

        $quote = $this->checkout->quote($model, $data['package'] ?? null, array_values($data['addons'] ?? []), $data['promo_code']);

        return response()->json([
            'code' => $quote['promo']?->code,
            'label' => $quote['member_discount'] > 0 ? 'Your socialrealestate.ai member price saves more than this code' : $quote['promo']?->label(),
            'discount_cents' => $quote['discount'],
            'total_cents' => $quote['total'],
        ]);
    }

    /** Pay a success fee that is due (Sprint 15C.4), to the agency's own Stripe account. */
    public function payFee(Request $request, string $order, Payments $payments): HttpResponse
    {
        $model = Order::query()->where('public_id', $order)->where('user_id', $this->seller($request)->id)->firstOrFail();
        abort_unless(in_array($model->kind, [OrderKind::SuccessFee, OrderKind::ExtraPortals], true) && $model->status === OrderStatus::Pending, 404); // Sprint 71.3: extra portals too
        $done = url('/seller/orders/'.$model->public_id);
        $url = $payments->checkout($model, $done, $done.'?checkout=cancelled');

        return $url === $done ? redirect($done) : Leave::to($url);
    }

    public function order(Request $request, string $order): Response
    {
        $model = Order::query()->where('public_id', $order)->where('user_id', $this->seller($request)->id)->with(['items', 'listing'])->firstOrFail();
        $invoice = Invoice::query()->where('order_id', $model->id)->where('type', '!=', InvoiceType::CreditNote)->first();

        return Inertia::render('areas/seller/order', [
            'order' => [
                'id' => $model->public_id,
                'kind' => $model->kind->value, // Sprint 15C.4: success fees are paid from this page
                'status' => $model->status->value,
                'settled' => $model->status->isSettled(),
                'items' => $model->items->map(fn ($i) => ['description' => $i->description, 'total_cents' => $i->total_cents])->values(),
                'discount_cents' => $model->discount_cents,
                'total_cents' => $model->total_cents,
                'gst_cents' => $model->gst_cents,
                'listing' => $model->listing?->displayAddress(),
                'listing_id' => $model->listing?->public_id,
                // What happens next depends on whether paying sent the listing to approval (Sprint 26.2).
                'listing_status' => $model->listing?->status->value,
                'listing_missing' => $model->listing === null ? null : $this->stillToAdd($model->listing),
                // Sprint 48.3: waiting for the pay-at-settlement partner.
                'pay_later' => $model->pay_later_partner !== null ? ['name' => PayLater::PARTNERS[$model->pay_later_partner]['name'] ?? $model->pay_later_partner, 'status' => $model->pay_later_status] : null,
            ],
            'invoice' => $invoice === null ? null : ['id' => $invoice->public_id, 'number' => $invoice->number, 'title' => $invoice->type->title()],
        ]);
    }

    /** The required details still to add, in words ("headline, description"), or null when done. */
    private function stillToAdd(Listing $listing): ?string
    {
        $needed = app(ListingChecks::class)->stillNeeded($listing); // Sprint 51.2: photos and floor plan too

        return $needed === [] ? null : implode(', ', array_map(fn (array $n) => mb_strtolower($n['label']), $needed));
    }

    /** All of the seller's receipts, tax invoices and adjustment notes. */
    public function receipts(Request $request): Response
    {
        $seller = $this->seller($request);

        return Inertia::render('areas/seller/receipts', [
            'orders' => Order::query()
                ->where('user_id', $seller->id)
                ->where('kind', OrderKind::SellerPackage)
                ->whereNotIn('status', ['pending', 'cancelled'])
                ->with(['items', 'listing', 'invoices'])
                ->latest('paid_at')
                ->get()
                ->map(fn (Order $o) => [
                    'id' => $o->public_id,
                    'paid_at' => $o->paid_at?->toIso8601String(),
                    'status' => $o->status->value,
                    'listing' => $o->listing?->displayAddress(),
                    'description' => $o->items->pluck('description')->join(', '),
                    'total_cents' => $o->total_cents,
                    'refunded_cents' => $o->refunded_cents,
                    'documents' => $o->invoices->map(fn (Invoice $i) => ['id' => $i->public_id, 'number' => $i->number, 'title' => $i->type->title()])->values(),
                ])->values(),
        ]);
    }

    private function listing(Request $request, string $publicId): Listing
    {
        return Listing::acrossAgencies()->where('public_id', $publicId)->where('seller_id', $this->seller($request)->id)->firstOrFail();
    }

    private function seller(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
