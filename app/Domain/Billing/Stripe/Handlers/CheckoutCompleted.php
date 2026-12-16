<?php

namespace App\Domain\Billing\Stripe\Handlers;

use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Payments;
use App\Domain\Billing\Stripe\StripeEventHandler;
use App\Domain\Campaigns\LetterboxOrders;
use App\Domain\Campaigns\Models\LetterboxOrder;
use App\Domain\Marketing\Marketplace\TemplateLibrary;
use App\Domain\Marketing\Models\TemplatePurchase;
use App\Domain\Network\Payouts;
use App\Domain\Sre\SreBilling;
use App\Domain\Sre\SrePayment;

/**
 * checkout.session.completed and async_payment_succeeded: the buyer has paid (card payments
 * are paid at once; some methods confirm later).
 */
class CheckoutCompleted implements StripeEventHandler
{
    public function __construct(private readonly Payments $payments, private readonly TemplateLibrary $templates) {}

    public function handle(StripeEvent $event): void
    {
        $session = $event->object();
        if (($session['mode'] ?? null) !== 'payment' || ($session['payment_status'] ?? null) !== 'paid') {
            return;
        }

        $metadata = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];

        // A network paying a payout run (Sprint 18.3).
        if (isset($metadata['network_payout_run_id']) && $event->account === null) {
            app(Payouts::class)->funded($session);

            return;
        }

        // An SRE package paid from the Pay now link (Sprint 48.2).
        if (isset($metadata['sre_payment_id'])) {
            $payment = SrePayment::query()->whereKey((int) $metadata['sre_payment_id'])->where('stripe_checkout_session_id', (string) ($session['id'] ?? ''))->first();
            $intent = $session['payment_intent'] ?? null;
            if ($payment !== null && is_string($intent)) {
                app(SreBilling::class)->paid($payment, $intent);
            }

            return;
        }

        // A letterbox drop (Sprint 12.5).
        if (isset($metadata['letterbox_order_id'])) {
            $order = LetterboxOrder::query()->whereKey((int) $metadata['letterbox_order_id'])->where('stripe_session_id', (string) ($session['id'] ?? ''))->first();
            if ($order !== null) {
                app(LetterboxOrders::class)->paid($order);
            }

            return;
        }

        // A template bought from the library (Sprint 12.3).
        if (isset($metadata['template_purchase_id'])) {
            $purchase = TemplatePurchase::query()->whereKey((int) $metadata['template_purchase_id'])->where('stripe_session_id', (string) ($session['id'] ?? ''))->first();
            if ($purchase !== null) {
                $intent = $session['payment_intent'] ?? null;
                $this->templates->paid($purchase, is_string($intent) ? $intent : null);
            }

            return;
        }
        $reference = $session['client_reference_id'] ?? ($metadata['order'] ?? null);
        $order = is_string($reference) ? Order::query()->where('public_id', $reference)->first() : null;
        if ($order === null) {
            return;
        }

        $intent = $session['payment_intent'] ?? null;
        $types = $session['payment_method_types'] ?? [];

        $this->payments->markPaid(
            $order,
            is_string($intent) ? $intent : null,
            is_array($types) && count($types) === 1 && is_string($types[0]) ? $types[0] : 'card',
        );
    }
}
