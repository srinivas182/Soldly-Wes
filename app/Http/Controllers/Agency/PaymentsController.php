<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Models\Order;
use App\Domain\Seller\SuccessFees\SuccessFees;
use App\Domain\Storefront\Payments\StripeConnect;
use App\Http\Controllers\Agency\Concerns\AgencyStorefront;
use App\Http\Controllers\Controller;
use App\Support\Leave;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/** Connecting the agency's own Stripe account, so sellers pay the agency directly. Principals only. */
class PaymentsController extends Controller
{
    use AgencyStorefront;

    public function __construct(private readonly StripeConnect $connect) {}

    public function show(Request $request): Response
    {
        $account = $this->storefront()->paymentAccount;

        return Inertia::render('areas/agency/payments', [
            'account' => $account === null ? null : [
                'status' => $account->status,
                'label' => $account->label(),
                'charges_enabled' => $account->charges_enabled,
                'payouts_enabled' => $account->payouts_enabled,
                'requirements' => $account->requirements ?? [],
                'connected_at' => $account->connected_at?->toIso8601String(),
            ],
            'returned' => $request->query('connect'),
            // Sprint 15C.4: success fees raised when the agency's private-sale homes sold.
            'successFees' => Order::query()->where('kind', OrderKind::SuccessFee)->where('agency_id', $this->storefront()->agency_id)
                ->with('listing')->latest('id')->limit(50)->get()->map(fn (Order $o) => [
                    'id' => $o->public_id,
                    'address' => $o->listing?->displayAddress(),
                    'seller' => $o->buyer_name,
                    'total_cents' => $o->total_cents,
                    'status' => $o->status->value,
                    'date' => $o->created_at?->setTimezone('Australia/Sydney')->format('j M Y'),
                ])->values(),
        ]);
    }

    /** Waive a success fee the seller hasn't paid (Sprint 15C.4). */
    public function waiveFee(Request $request, string $order, SuccessFees $fees): RedirectResponse
    {
        $model = Order::query()->where('public_id', $order)->where('agency_id', $this->storefront()->agency_id)->firstOrFail();
        $fees->waive($model, $this->actor($request));

        return back()->with('status', 'Success fee waived. The seller has nothing to pay.');
    }

    public function connect(Request $request): HttpResponse
    {
        return Leave::to($this->connect->onboardingUrl(
            $this->storefront()->load(['paymentAccount', 'agency']),
            $this->actor($request),
            url('/agency/payments/return'),
            url('/agency/payments/refresh'),
        ));
    }

    /** Stripe sends the agency back here when onboarding is done (or paused). */
    public function returned(): RedirectResponse
    {
        $account = $this->storefront()->paymentAccount;
        if ($account !== null) {
            try {
                $this->connect->refresh($account);
            } catch (Throwable $e) {
                report($e); // the account.updated webhook catches up
            }
        }

        return redirect('/agency/payments?connect=returned');
    }

    /** Stripe's onboarding link expired: make a fresh one. */
    public function refresh(Request $request): HttpResponse
    {
        return $this->connect($request);
    }
}
