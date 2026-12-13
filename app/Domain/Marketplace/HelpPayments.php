<?php

namespace App\Domain\Marketplace;

use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Billing\Stripe\StripeException;
use App\Domain\Marketplace\Models\HelpTask;
use App\Support\Brand;
use RuntimeException;

/**
 * Pay when done (Sprint 10 decision 3). The seller's card is checked and saved on SoldSolo's
 * Stripe account at booking (a Checkout session in setup mode). When the job is confirmed, the
 * card is copied to the agency's own connected Stripe account and charged there as a direct
 * charge, with SoldSolo's fee as the application fee. The agency is the merchant and issues the
 * receipt; refunds go through the same account.
 */
class HelpPayments
{
    public function __construct(private readonly StripeClient $stripe) {}

    public function configured(): bool
    {
        return $this->stripe->configured();
    }

    /** Where to send the seller to check and save their card. */
    public function setupUrl(HelpTask $task, string $successUrl, string $cancelUrl): string
    {
        if ($task->stripe_customer_id === null) {
            $customer = $this->stripe->post('/v1/customers', [
                'email' => $task->seller->email,
                'name' => $task->seller->name,
                'metadata' => ['user_id' => $task->seller_id],
            ], null, 'help-customer-'.$task->id);
            $task->forceFill(['stripe_customer_id' => (string) $customer['id']])->save();
        }
        $session = $this->stripe->post('/v1/checkout/sessions', [
            'mode' => 'setup',
            'currency' => 'aud',
            'customer' => $task->stripe_customer_id,
            'payment_method_types' => ['card'],
            'success_url' => $successUrl.(str_contains($successUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
            'metadata' => ['help_task_id' => $task->id],
        ], null, 'help-setup-'.$task->id.'-'.now()->timestamp);

        return (string) $session['url'];
    }

    /** The seller came back from Stripe: keep the saved card. Returns false if no card was saved. */
    public function completeSetup(HelpTask $task, string $sessionId): bool
    {
        $session = $this->stripe->get('/v1/checkout/sessions/'.rawurlencode($sessionId), ['expand' => ['setup_intent']]);
        if (($session['metadata']['help_task_id'] ?? null) != $task->id) {
            return false;
        }
        $method = $session['setup_intent']['payment_method'] ?? null;
        if (! is_string($method) || $method === '') {
            return false;
        }
        $task->forceFill(['stripe_payment_method' => $method])->save();

        return true;
    }

    /**
     * Charges the agency's own Stripe account, off-session. Returns the amount charged.
     *
     * @throws StripeException when the card is declined
     */
    public function charge(HelpTask $task, int $amountCents, string $why): int
    {
        if ($amountCents <= 0) {
            return 0;
        }
        $account = $task->agency?->storefront?->paymentAccount?->stripe_account_id;
        if ($account === null || $task->stripe_payment_method === null || $task->stripe_customer_id === null) {
            throw new RuntimeException('This task has no saved card or the agency has no connected Stripe account.');
        }
        $copy = $this->stripe->post('/v1/payment_methods', ['customer' => $task->stripe_customer_id, 'payment_method' => $task->stripe_payment_method], $account, "help-pm-{$task->id}-{$why}-{$task->stripe_payment_method}");
        $fee = (int) round($amountCents * (int) config('marketplace.fee_bps') / 10000);
        $intent = $this->stripe->post('/v1/payment_intents', [
            'amount' => $amountCents,
            'currency' => 'aud',
            'payment_method' => (string) $copy['id'],
            'confirm' => 'true',
            'off_session' => 'true',
            'application_fee_amount' => $fee,
            'description' => ''.Brand::name()." Get Help: {$task->label()}, {$task->address}",
            'receipt_email' => $task->seller->email,
            'metadata' => ['help_task_id' => $task->id, 'why' => $why],
        ], $account, "help-charge-{$task->id}-{$why}-{$task->stripe_payment_method}");

        $task->forceFill(['stripe_payment_intent' => (string) $intent['id'], 'charged_cents' => $task->charged_cents + $amountCents, 'fee_cents' => $task->fee_cents + $fee])->save();

        return $amountCents;
    }

    /** Refunds a charge (and SoldSolo's fee with it). */
    public function refund(HelpTask $task, int $amountCents): void
    {
        $account = $task->agency?->storefront?->paymentAccount?->stripe_account_id;
        if ($amountCents <= 0 || $account === null || $task->stripe_payment_intent === null) {
            return;
        }
        $this->stripe->post('/v1/refunds', ['payment_intent' => $task->stripe_payment_intent, 'amount' => $amountCents, 'refund_application_fee' => 'true'], $account, "help-refund-{$task->id}-{$amountCents}-".$task->refunded_cents);
        $task->forceFill(['refunded_cents' => $task->refunded_cents + $amountCents])->save();
    }
}
