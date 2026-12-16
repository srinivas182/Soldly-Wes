<?php

namespace App\Domain\Sre;

use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;

/**
 * socialrealestate.ai's own Stripe account on Soldly's platform (Sprint 48.1): an Express connected
 * account HQ sets up with Stripe's onboarding, so SRE is paid by Stripe directly. Off until HQ
 * switches "Pay SRE through Stripe" on and SRE's account can take payments.
 */
class SreStripe
{
    public function __construct(private readonly StripeClient $stripe, private readonly Settings $settings, private readonly AuditLogger $audit) {}

    public function account(): ?string
    {
        $id = $this->settings->get('sre.stripe.account');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /** Stripe says SRE's account can take payments and receive transfers. */
    public function ready(): bool
    {
        return $this->account() !== null && (bool) $this->settings->get('sre.stripe.charges_enabled', false) && (bool) $this->settings->get('sre.stripe.payouts_enabled', false);
    }

    public function switchedOn(): bool
    {
        return (bool) $this->settings->get('sre.stripe.enabled', false);
    }

    /** SRE is paid through Stripe: HQ switched it on and the account is ready. */
    public function enabled(): bool
    {
        return $this->switchedOn() && $this->ready() && $this->stripe->configured();
    }

    public function turn(bool $on, User $by): void
    {
        $this->settings->set('sre.stripe.enabled', $on);
        $this->audit->log('sre.stripe_switched', null, [], ['on' => $on], $by);
    }

    /** Stripe's own onboarding page for SRE (the account is made the first time). */
    public function onboardingUrl(User $by, string $returnUrl, string $refreshUrl): string
    {
        $account = $this->account();
        if ($account === null) {
            $created = $this->stripe->post('/v1/accounts', [
                'type' => 'express',
                'country' => 'AU',
                'email' => (string) config('sre.partner.support_email', ''),
                'business_type' => 'company',
                'business_profile' => ['name' => (string) config('sre.partner.legal_name', 'socialrealestate.ai'), 'url' => (string) config('sre.partner.website', 'https://socialrealestate.ai')],
                'capabilities' => ['card_payments' => ['requested' => true], 'transfers' => ['requested' => true]],
                'metadata' => ['partner' => 'sre'],
            ], idempotencyKey: 'soldly-sre-express-account');
            $account = (string) $created['id'];
            $this->settings->set('sre.stripe.account', $account);
            $this->audit->log('sre.stripe_account_created', null, [], ['account' => $account], $by);
        }
        $link = $this->stripe->post('/v1/account_links', ['account' => $account, 'type' => 'account_onboarding', 'return_url' => $returnUrl, 'refresh_url' => $refreshUrl]);

        return (string) $link['url'];
    }

    /**
     * Ask Stripe how SRE's account stands (after onboarding, and from account.updated).
     *
     * @param  array<string, mixed>|null  $object  the account from a webhook, or null to fetch it
     */
    public function sync(?array $object = null): void
    {
        $account = $this->account();
        if ($account === null) {
            return;
        }
        $object ??= $this->stripe->get('/v1/accounts/'.$account);
        if (($object['id'] ?? null) !== $account) {
            return;
        }
        $this->settings->set('sre.stripe.charges_enabled', (bool) ($object['charges_enabled'] ?? false));
        $this->settings->set('sre.stripe.payouts_enabled', (bool) ($object['payouts_enabled'] ?? false));
        $this->settings->set('sre.stripe.details_submitted', (bool) ($object['details_submitted'] ?? false));
    }

    /** @return array{account: string|null, ready: bool, on: bool, details_submitted: bool} */
    public function status(): array
    {
        return ['account' => $this->account(), 'ready' => $this->ready(), 'on' => $this->switchedOn(), 'details_submitted' => (bool) $this->settings->get('sre.stripe.details_submitted', false)];
    }
}
