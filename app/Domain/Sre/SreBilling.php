<?php

namespace App\Domain\Sre;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Customers;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Billing\Stripe\StripeException;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Sre\Notifications\SrePaymentNeeded;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * SRE packages billed automatically (Sprint 48.2): charged at once in SRE's name to the saved card
 * (the agency's by default, or the agent's own), the order sent to SRE only when paid. Otherwise
 * the payer gets a "Pay now" link; unpaid after 7 days, the order is cancelled and SRE told.
 */
class SreBilling
{
    public const CANCEL_AFTER_DAYS = 7;

    public const RETRIES = 3;

    public function __construct(
        private readonly StripeClient $stripe,
        private readonly SreStripe $sre,
        private readonly Customers $customers,
        private readonly AuditLogger $audit,
    ) {}

    /** Charge a new SRE order. Returns the payment; the order is sent to SRE by the caller when paid. */
    public function charge(SreOrder $order, Listing $listing, User $by): SrePayment
    {
        $agency = $listing->agency_id !== null ? Agency::query()->find($listing->agency_id) : null;
        $byAgency = $agency !== null && ($agency->sre_billing ?? 'agency') === 'agency';
        $payment = SrePayment::query()->create([
            'kind' => 'package', 'sre_order_id' => $order->id, 'listing_id' => $listing->id, 'agency_id' => $listing->agency_id,
            'payer_user_id' => $by->id, 'payer' => $byAgency ? 'agency' : 'user', 'amount_cents' => $order->price_cents, 'status' => 'pending',
            'pay_token' => Str::random(40),
        ]);

        return $this->attempt($payment);
    }

    /** Try the saved card, off session. */
    public function attempt(SrePayment $payment): SrePayment
    {
        $customer = $this->customer($payment);
        $card = $this->customers->savedCard($customer);
        $payment->forceFill(['attempts' => $payment->attempts + 1])->save();
        if ($customer === null || $card === null) {
            return $this->needsPayer($payment, 'No card is saved yet.');
        }
        try {
            $intent = $this->stripe->post('/v1/payment_intents', [
                'amount' => $payment->amount_cents, 'currency' => 'aud', 'customer' => $customer, 'payment_method' => $card,
                'off_session' => 'true', 'confirm' => 'true',
                // SRE is the seller: its name is on the statement and the money goes to its account.
                'on_behalf_of' => (string) $this->sre->account(), 'transfer_data' => ['destination' => (string) $this->sre->account()],
                'description' => $this->describe($payment), 'metadata' => ['sre_payment_id' => (string) $payment->id],
            ], idempotencyKey: 'sre-payment-'.$payment->id.'-'.$payment->attempts);
        } catch (StripeException $e) {
            return $this->needsPayer($payment, $e->getMessage(), $e->stripeCode === 'authentication_required' ? 'needs_action' : 'failed');
        }
        if (($intent['status'] ?? null) === 'succeeded') {
            return $this->paid($payment, (string) $intent['id']);
        }

        return $this->needsPayer($payment, 'Your bank asked you to confirm this payment.', 'needs_action', is_string($intent['id'] ?? null) ? $intent['id'] : null);
    }

    /** Paid (at once, or from the Pay now link): the order goes to SRE. */
    public function paid(SrePayment $payment, string $intent): SrePayment
    {
        if ($payment->status === 'paid') {
            return $payment;
        }
        $payment->forceFill(['status' => 'paid', 'stripe_payment_intent_id' => $intent, 'paid_at' => now(), 'last_error' => null])->save();
        $this->audit->log('sre.payment_paid', $payment->listing, [], ['payment' => $payment->id, 'cents' => $payment->amount_cents]);
        $order = $payment->sreOrder;
        if ($order !== null && $order->status === 'awaiting_payment') {
            app(SrePackages::class)->send($order);
        }

        return $payment;
    }

    /** Stripe Checkout for the Pay now link, in SRE's name; it also saves the card. */
    public function checkoutUrl(SrePayment $payment, string $successUrl, string $cancelUrl): string
    {
        abort_unless(in_array($payment->status, ['pending', 'needs_action', 'failed'], true), 410);
        $session = $this->stripe->post('/v1/checkout/sessions', [
            'mode' => 'payment',
            'customer' => (string) $this->customer($payment, create: true),
            'success_url' => $successUrl, 'cancel_url' => $cancelUrl,
            'payment_method_types' => ['card'],
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'aud', 'unit_amount' => $payment->amount_cents, 'product_data' => ['name' => $this->describe($payment)]]]],
            'payment_intent_data' => ['on_behalf_of' => (string) $this->sre->account(), 'transfer_data' => ['destination' => (string) $this->sre->account()],
                'setup_future_usage' => 'off_session', 'metadata' => ['sre_payment_id' => (string) $payment->id]],
            'metadata' => ['sre_payment_id' => (string) $payment->id],
        ], idempotencyKey: 'sre-checkout-'.$payment->id.'-'.$payment->attempts.'-'.now()->format('YmdH'));
        $payment->forceFill(['stripe_checkout_session_id' => $session['id'] ?? null])->save();

        return (string) $session['url'];
    }

    /**
     * Unpaid after 7 days: cancelled, and SRE told. Earlier, a failed card is tried again once a day.
     *
     * @return array{cancelled: int, retried: int}
     */
    public function sweep(): array
    {
        $cancelled = 0;
        $retried = 0;
        foreach (SrePayment::query()->where('kind', 'package')->whereIn('status', ['pending', 'needs_action', 'failed'])->with('sreOrder')->get() as $payment) {
            if ($payment->created_at !== null && $payment->created_at->lte(now()->subDays(self::CANCEL_AFTER_DAYS))) {
                $payment->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
                $payment->sreOrder?->forceFill(['status' => 'cancelled'])->save();
                $this->audit->log('sre.payment_cancelled', $payment->listing, [], ['payment' => $payment->id]);
                $cancelled++;
            } elseif ($payment->status === 'failed' && $payment->attempts < self::RETRIES && $payment->updated_at?->lte(now()->subDay())) {
                $this->attempt($payment);
                $retried++;
            }
        }

        return ['cancelled' => $cancelled, 'retried' => $retried];
    }

    /** A full refund, taking the money back from SRE's account. */
    public function refund(SrePayment $payment, User $by): void
    {
        abort_unless($payment->status === 'paid' && $payment->stripe_payment_intent_id !== null, 422);
        $this->stripe->post('/v1/refunds', ['payment_intent' => $payment->stripe_payment_intent_id, 'reverse_transfer' => 'true', 'metadata' => ['sre_payment_id' => (string) $payment->id]],
            idempotencyKey: 'sre-refund-'.$payment->id);
        $payment->forceFill(['status' => 'refunded', 'refunded_at' => now()])->save();
        if ($payment->kind === 'package') {
            $payment->sreOrder?->forceFill(['status' => 'cancelled'])->save();
        }
        $this->audit->log('sre.payment_refunded', $payment->listing, [], ['payment' => $payment->id, 'cents' => $payment->amount_cents], $by);
    }

    private function needsPayer(SrePayment $payment, string $why, string $status = 'pending', ?string $intent = null): SrePayment
    {
        $payment->forceFill(['status' => $status, 'last_error' => mb_substr($why, 0, 250), 'stripe_payment_intent_id' => $intent ?? $payment->stripe_payment_intent_id])->save();
        $listing = $payment->listing;
        $url = url('/sre-payments/'.$payment->pay_token);
        $to = collect([$payment->payer_user_id !== null ? User::query()->find($payment->payer_user_id) : null]);
        if ($payment->payer === 'agency' && $payment->agency_id !== null) {
            $to = $to->concat(Agency::query()->find($payment->agency_id)?->members()->wherePivot('role', AgencyRole::Principal->value)->get() ?? []);
        }
        Notification::send($to->filter()->unique('id')->values(), new SrePaymentNeeded($payment, (string) ($payment->sreOrder->name ?? 'SRE package'), (string) $listing?->displayAddress(), $url));
        $this->audit->log('sre.payment_needed', $listing, [], ['payment' => $payment->id, 'why' => $why]);

        return $payment;
    }

    private function customer(SrePayment $payment, bool $create = false): ?string
    {
        if ($payment->payer === 'agency' && $payment->agency_id !== null) {
            return Agency::query()->whereKey($payment->agency_id)->value('stripe_customer_id');
        }
        $user = $payment->payer_user_id !== null ? User::query()->find($payment->payer_user_id) : null;
        if ($user === null) {
            return null;
        }

        return $create ? $this->customers->forUser($user) : $user->stripe_customer_id;
    }

    private function describe(SrePayment $payment): string
    {
        return 'socialrealestate.ai '.($payment->sreOrder->name ?? 'package').' for '.($payment->listing?->displayAddress() ?? 'a listing');
    }
}
