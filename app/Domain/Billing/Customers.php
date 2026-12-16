<?php

namespace App\Domain\Billing;

use App\Domain\Billing\Stripe\StripeClient;
use App\Models\User;

/**
 * A person's own Stripe customer on Soldly's account (Sprint 48.1), so a card they choose to save is
 * used again for Soldly and socialrealestate.ai. Cards are held only by Stripe.
 */
class Customers
{
    public function __construct(private readonly StripeClient $stripe) {}

    public function forUser(User $user): string
    {
        if ($user->stripe_customer_id !== null) {
            return $user->stripe_customer_id;
        }
        $customer = $this->stripe->post('/v1/customers', [
            'name' => $user->name, 'email' => $user->email, 'metadata' => ['user_id' => (string) $user->id], 'preferred_locales' => ['en-AU'],
        ], idempotencyKey: 'soldly-user-customer-'.$user->id);
        $user->forceFill(['stripe_customer_id' => (string) $customer['id']])->save();

        return (string) $customer['id'];
    }

    /**
     * The card saved on a customer, if any: the default, or the newest card.
     */
    public function savedCard(?string $customer): ?string
    {
        if ($customer === null) {
            return null;
        }
        $c = $this->stripe->get('/v1/customers/'.$customer);
        $default = $c['invoice_settings']['default_payment_method'] ?? null;
        if (is_string($default) && $default !== '') {
            return $default;
        }
        $cards = $this->stripe->get('/v1/payment_methods', ['customer' => $customer, 'type' => 'card', 'limit' => 1]);
        $id = $cards['data'][0]['id'] ?? null;

        return is_string($id) ? $id : null;
    }

    /** "Remove my card": every saved card comes off the customer. */
    public function removeCards(User $user): int
    {
        if ($user->stripe_customer_id === null) {
            return 0;
        }
        $n = 0;
        foreach (($this->stripe->get('/v1/payment_methods', ['customer' => $user->stripe_customer_id, 'type' => 'card', 'limit' => 20])['data'] ?? []) as $pm) {
            if (is_string($pm['id'] ?? null)) {
                $this->stripe->post('/v1/payment_methods/'.$pm['id'].'/detach');
                $n++;
            }
        }

        return $n;
    }
}
