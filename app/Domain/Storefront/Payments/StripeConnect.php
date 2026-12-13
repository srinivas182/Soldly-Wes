<?php

namespace App\Domain\Storefront\Payments;

use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\Models\StorefrontPaymentAccount;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Validation\ValidationException;

/**
 * Connects an agency storefront to the agency's own Stripe account (Stripe Connect, standard
 * accounts). Sellers then pay the agency directly; SoldSolo takes no fee per seller at launch.
 */
class StripeConnect
{
    public function __construct(private readonly StripeClient $stripe, private readonly AuditLogger $audit) {}

    /** Stripe's hosted onboarding page for this storefront's account, creating the account first if needed. */
    public function onboardingUrl(Storefront $storefront, User $by, string $returnUrl, string $refreshUrl): string
    {
        if ($storefront->is_house || $storefront->agency_id === null) {
            throw ValidationException::withMessages(['stripe' => Brand::name().'\'s own storefront takes payments on '.Brand::name().'\'s Stripe account.']);
        }

        $account = $storefront->paymentAccount;
        if ($account === null || $account->status === 'disconnected') {
            $agency = $storefront->agency;
            $created = $this->stripe->post('/v1/accounts', [
                'type' => 'standard',
                'country' => 'AU',
                'email' => $agency->email ?? $by->email,
                'business_profile' => ['name' => $storefront->name, 'url' => $storefront->url()],
                'metadata' => ['storefront_id' => (string) $storefront->id, 'agency_id' => (string) $storefront->agency_id],
            ], idempotencyKey: 'soldly-connect-'.$storefront->id.'-'.($account->id ?? 0));

            $account = StorefrontPaymentAccount::query()->updateOrCreate(['storefront_id' => $storefront->id], [
                'stripe_account_id' => (string) $created['id'],
                'status' => 'pending',
                'charges_enabled' => false,
                'payouts_enabled' => false,
                'details_submitted' => false,
                'connected_at' => null,
            ]);
            $this->audit->log('storefront.stripe_account_created', $storefront, [], ['account' => $account->stripe_account_id], $by);
        }

        $link = $this->stripe->post('/v1/account_links', [
            'account' => $account->stripe_account_id,
            'type' => 'account_onboarding',
            'return_url' => $returnUrl,
            'refresh_url' => $refreshUrl,
        ]);

        return (string) $link['url'];
    }

    /** Ask Stripe for the account's current state (used when the agency comes back from onboarding). */
    public function refresh(StorefrontPaymentAccount $account): StorefrontPaymentAccount
    {
        $this->sync($this->stripe->get('/v1/accounts/'.$account->stripe_account_id));

        return $account->refresh();
    }

    /**
     * Mirror a Stripe account object (account.updated webhook or a refresh).
     *
     * @param  array<string, mixed>  $object
     */
    public function sync(array $object): void
    {
        $account = StorefrontPaymentAccount::query()->where('stripe_account_id', $object['id'] ?? '')->first();
        if ($account === null) {
            return;
        }

        $charges = (bool) ($object['charges_enabled'] ?? false);
        $details = (bool) ($object['details_submitted'] ?? false);
        $due = $object['requirements']['currently_due'] ?? [];

        $status = match (true) {
            $charges && $details => 'active',
            $details => 'restricted',
            default => 'pending',
        };

        $before = $account->status;
        $account->forceFill([
            'status' => $status,
            'charges_enabled' => $charges,
            'payouts_enabled' => (bool) ($object['payouts_enabled'] ?? false),
            'details_submitted' => $details,
            'requirements' => is_array($due) ? array_values(array_filter($due, 'is_string')) : [],
            'connected_at' => $status === 'active' ? ($account->connected_at ?? now()) : $account->connected_at,
        ])->save();

        if ($before !== $status) {
            $this->audit->log('storefront.stripe_status_changed', $account->storefront, ['status' => $before], ['status' => $status]);
        }
    }

    /** The agency disconnected SoldSolo from its Stripe account. */
    public function disconnected(string $stripeAccountId): void
    {
        $account = StorefrontPaymentAccount::query()->where('stripe_account_id', $stripeAccountId)->first();
        if ($account !== null) {
            $account->forceFill(['status' => 'disconnected', 'charges_enabled' => false, 'payouts_enabled' => false])->save();
            $this->audit->log('storefront.stripe_disconnected', $account->storefront);
        }
    }
}
