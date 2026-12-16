<?php

namespace App\Http\Controllers;

use App\Domain\Sre\SreBilling;
use App\Domain\Sre\SrePayment;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** The "Pay now" link for an SRE package (Sprint 48.2). The secret link is the key; no account needed. */
class SrePayController extends Controller
{
    public function __construct(private readonly SreBilling $billing) {}

    public function show(string $token): Response
    {
        $payment = $this->payment($token);

        return Inertia::render('sre-pay', [
            'token' => $token,
            'status' => $payment->status,
            'package' => $payment->sreOrder->name ?? 'SRE package',
            'address' => $payment->listing?->displayAddress(),
            'amount_cents' => $payment->amount_cents,
            'done' => request()->boolean('done'),
        ]);
    }

    public function pay(string $token): SymfonyResponse
    {
        $payment = $this->payment($token);
        if (! in_array($payment->status, ['pending', 'needs_action', 'failed'], true)) {
            return redirect('/sre-payments/'.$token);
        }

        return Inertia::location($this->billing->checkoutUrl($payment, url('/sre-payments/'.$token.'?done=1'), url('/sre-payments/'.$token)));
    }

    private function payment(string $token): SrePayment
    {
        return SrePayment::query()->with(['sreOrder', 'listing'])->where('pay_token', $token)->where('kind', 'package')->firstOrFail();
    }
}
